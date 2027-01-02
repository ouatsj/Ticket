import 'package:esc_pos_utils_plus/esc_pos_utils_plus.dart';
import 'package:flutter/services.dart';
import 'package:flutter_pos_printer_platform_image_3/flutter_pos_printer_platform_image_3.dart';
import 'package:image/image.dart' as img;
import 'package:intl/intl.dart';
import 'package:sunmi_printer_plus/sunmi_printer_plus.dart';

import '../config.dart';
import '../models.dart';
import 'secure_store.dart';

/// L'ESC/POS encode en latin1. Le format français met un espace insécable
/// étroit (U+202F) dans les montants à partir de 1 000, ce qui fait échouer
/// l'impression avec « Invalid argument (string) ».
String texteImprimante(String texte) {
  final propre = texte
      .replaceAll('\u202F', ' ')
      .replaceAll('\u00A0', ' ')
      .replaceAll('\u2009', ' ')
      .replaceAll('\u2019', "'")
      .replaceAll('\u2018', "'")
      .replaceAll('\u201C', '"')
      .replaceAll('\u201D', '"')
      .replaceAll('–', '-')
      .replaceAll('—', '-')
      .replaceAll('€', 'EUR')
      .replaceAll('œ', 'oe')
      .replaceAll('Œ', 'OE');
  final sortie = StringBuffer();
  for (final rune in propre.runes) {
    if (rune <= 0xFF) sortie.writeCharCode(rune);
  }
  return sortie.toString();
}

/// Largeur utile d'une ligne, en caractères de taille normale.
int colonnesTicket(int papierMm, {PosTextSize largeur = PosTextSize.size1}) {
  final base = papierMm == 80 ? 48 : 32;
  if (largeur == PosTextSize.size2) return base ~/ 2;
  if (largeur == PosTextSize.size3) return base ~/ 3;
  return base;
}

List<String> _motsTicket(String texte) {
  final propre = texteImprimante(texte).trim().replaceAll(RegExp(r'\s+'), ' ');
  if (propre.isEmpty) return const [];
  return propre.split(' ');
}

/// Coupe le texte à la largeur du papier, sans dépasser une ligne.
List<String> _couperTicket(String texte, int largeur) {
  final lignes = <String>[];
  var courante = '';
  for (final mot in _motsTicket(texte)) {
    var reste = mot;
    while (reste.length > largeur) {
      if (courante.isNotEmpty) {
        lignes.add(courante);
        courante = '';
      }
      lignes.add(reste.substring(0, largeur));
      reste = reste.substring(largeur);
    }
    if (reste.isEmpty) continue;
    final essai = courante.isEmpty ? reste : '$courante $reste';
    if (essai.length <= largeur) {
      courante = essai;
    } else {
      lignes.add(courante);
      courante = reste;
    }
  }
  if (courante.isNotEmpty) lignes.add(courante);
  return lignes;
}

String _justifierLigne(String ligne, int largeur) {
  final mots = ligne.split(' ');
  if (mots.length < 2 || ligne.length >= largeur) {
    return ligne.padRight(largeur);
  }
  final lettres = mots.fold<int>(0, (n, m) => n + m.length);
  var espaces = largeur - lettres;
  final trous = mots.length - 1;
  final base = espaces ~/ trous;
  var extra = espaces % trous;
  final out = StringBuffer(mots.first);
  for (var i = 1; i < mots.length; i++) {
    out.write(' ' * (base + (extra > 0 ? 1 : 0)));
    if (extra > 0) extra--;
    out.write(mots[i]);
  }
  return out.toString();
}

/// Lignes justifiées : dès qu'une ligne a plusieurs mots, les deux bords sont alignés.
List<String> texteJustifie(String texte, int largeur) {
  final coupe = _couperTicket(texte, largeur);
  if (coupe.isEmpty) return const [];
  return <String>[for (final ligne in coupe) _justifierLigne(ligne, largeur)];
}

/// Libellé à gauche, valeur à droite, sur la largeur du papier.
List<String> ligneDeuxColonnes(String gauche, String droite, int largeur) {
  final g = texteImprimante(gauche).trim();
  final d = texteImprimante(droite).trim();
  if (g.isEmpty) return texteJustifie(d, largeur);
  if (d.isEmpty) return texteJustifie(g, largeur);
  if (g.length + 1 + d.length <= largeur) {
    return <String>[g + (' ' * (largeur - g.length - d.length)) + d];
  }
  return <String>[...texteJustifie(g, largeur), ...texteJustifie(d, largeur)];
}

class ImpressionException implements Exception {
  ImpressionException(this.message);

  final String message;

  @override
  String toString() => message;
}

class ImprimanteVue {
  ImprimanteVue({
    required this.mode,
    required this.nom,
    this.adresse,
    this.vendorId,
    this.productId,
    this.ble = false,
  });

  factory ImprimanteVue.depuisChoix(Map<String, dynamic> c) => ImprimanteVue(
        mode: '${c['mode']}',
        nom: '${c['nom'] ?? 'Imprimante'}',
        adresse: c['adresse']?.toString(),
        vendorId: c['vendorId']?.toString(),
        productId: c['productId']?.toString(),
        ble: c['ble'] == true,
      );

  final String mode;
  final String nom;
  final String? adresse;
  final String? vendorId;
  final String? productId;
  final bool ble;

  String get cle => '$mode|${adresse ?? ''}|${vendorId ?? ''}|${productId ?? ''}|$ble|$nom';

  String get detail {
    if (mode == 'sunmi') return 'Imprimante intégrée';
    if (mode == 'usb') return 'USB';
    return ble ? 'Bluetooth LE' : 'Bluetooth';
  }

  Map<String, dynamic> versChoix({required int papierMm}) => {
        'mode': mode,
        'nom': nom,
        'adresse': adresse,
        'vendorId': vendorId,
        'productId': productId,
        'ble': ble,
        'papierMm': papierMm,
      };
}

/// Imprimante POS du terminal. Le premier test enregistre le choix, les suivants le reprennent.
class TicketPrinter {
  TicketPrinter({SecureStore? store}) : store = store ?? SecureStore();

  final SecureStore store;
  static const _appareil = MethodChannel('rakieta.convoyeur/appareil');

  Map<String, dynamic>? _choix;
  Future<void>? _liaisonSunmi;

  Future<Map<String, dynamic>?> choix() async => _choix ??= await store.imprimante();

  Future<bool> configuree() async => (await choix()) != null;

  Future<void> enregistrer(ImprimanteVue imprimante, {int papierMm = 58}) async {
    final c = imprimante.versChoix(papierMm: papierMm);
    await _libererLiaison();
    await store.enregistrerImprimante(c);
    _choix = c;
    await _connecter(c);
  }

  Future<void> libererEcran() async {
    try {
      await _appareil.invokeMethod('libererEcran');
    } catch (_) {}
  }

  Future<void> reprendreEcran() async {
    try {
      await _appareil.invokeMethod('reprendreEcran');
    } catch (_) {}
  }

  Future<void> _autoriserImprimante() async {
    try {
      await _appareil.invokeMethod('autoriserImprimante');
    } catch (_) {}
  }

  Future<bool> _terminalSunmi() async {
    try {
      final fabricant = await _appareil.invokeMethod<String>('fabricant');
      return (fabricant ?? '').toLowerCase().contains('sunmi');
    } catch (_) {
      return false;
    }
  }

  Future<List<ImprimanteVue>> lister() async {
    await libererEcran();
    await _autoriserImprimante();
    final vues = <ImprimanteVue>[];
    final vus = <String>{};

    void ajouter(ImprimanteVue v) {
      if (vus.add(v.cle)) vues.add(v);
    }

    if (await _sunmiPret() || await _terminalSunmi()) {
      ajouter(ImprimanteVue(mode: 'sunmi', nom: 'Imprimante intégrée'));
    }

    try {
      await for (final d in PrinterManager.instance.discovery(type: PrinterType.usb)) {
        ajouter(ImprimanteVue(
          mode: 'usb',
          nom: d.name.isEmpty ? 'Imprimante USB' : d.name,
          vendorId: d.vendorId,
          productId: d.productId,
        ));
      }
    } catch (_) {}

    try {
      await for (final d in BluetoothPrinterConnector.instance.discovery(timeout: const Duration(seconds: 2))) {
        ajouter(ImprimanteVue(
          mode: 'bluetooth',
          nom: d.name.isEmpty ? 'Imprimante Bluetooth' : d.name,
          adresse: d.address,
        ));
      }
    } catch (_) {}

    try {
      await for (final d in BluetoothPrinterConnector.instance.discovery(isBle: true, timeout: const Duration(seconds: 6))) {
        ajouter(ImprimanteVue(
          mode: 'bluetooth',
          nom: d.name.isEmpty ? 'Imprimante Bluetooth' : d.name,
          adresse: d.address,
          ble: true,
        ));
      }
    } catch (_) {}

    return vues;
  }

  Future<void> preparer() async {
    final c = await choix();
    if (c == null) return;
    if ('${c['mode']}' == 'sunmi') {
      await _preparerSunmi();
      return;
    }
    await _connecter(c);
  }

  Future<void> _preparerSunmi() {
    return _liaisonSunmi ??= _relierSunmi();
  }

  Future<void> _relierSunmi() async {
    if (await _lireStatutSunmi() != null) return;
    for (var i = 0; i < 6; i++) {
      await Future<void>.delayed(const Duration(milliseconds: 300));
      if (await _lireStatutSunmi() != null) return;
    }
    try {
      await SunmiPrinterPlus().rebindPrinter().timeout(const Duration(seconds: 3));
    } catch (_) {}
    if (await _lireStatutSunmi() != null) return;
    _liaisonSunmi = null;
  }

  Future<bool> _sunmiPret() async {
    await _preparerSunmi();
    return (await _lireStatutSunmi()) != null;
  }

  Future<String?> _lireStatutSunmi() async {
    try {
      final s = await SunmiConfig.getStatus();
      if (s == null || s.isEmpty || s == 'UNKNOWN') return null;
      return s;
    } catch (_) {
      return null;
    }
  }

  Future<void> _libererLiaison() async {
    try {
      await PrinterManager.instance.disconnect(type: PrinterType.usb);
    } catch (_) {}
    try {
      await PrinterManager.instance.disconnect(type: PrinterType.bluetooth);
    } catch (_) {}
  }

  Future<void> _attendreUsb() async {
    for (var i = 0; i < 40; i++) {
      if (PrinterManager.instance.currentStatusUSB == USBStatus.connected) return;
      await Future<void>.delayed(const Duration(milliseconds: 500));
    }
    throw ImpressionException('Autorisez l\'accès USB à l\'imprimante, puis réessayez.');
  }

  Future<void> _connecter(Map<String, dynamic> c) async {
    final mode = '${c['mode']}';
    if (mode == 'sunmi') {
      if (!await _sunmiPret() && !await _terminalSunmi()) {
        throw ImpressionException('Imprimante intégrée indisponible. Choisissez l\'imprimante POS.');
      }
      await _preparerSunmi();
      return;
    }
    if (mode == 'usb') {
      final vendorId = '${c['vendorId'] ?? ''}';
      final productId = '${c['productId'] ?? ''}';
      if (vendorId.isEmpty || productId.isEmpty) {
        throw ImpressionException('Imprimante USB incomplète. Choisissez-la à nouveau.');
      }
      if (PrinterManager.instance.currentStatusUSB == USBStatus.connected) return;
      await libererEcran();
      final ok = await PrinterManager.instance.connect(
        type: PrinterType.usb,
        model: UsbPrinterInput(
          name: '${c['nom']}',
          vendorId: vendorId,
          productId: productId,
        ),
      );
      if (!ok) throw ImpressionException('Connexion USB refusée. Autorisez l\'imprimante, puis réessayez.');
      await _attendreUsb();
      await reprendreEcran();
      return;
    }
    if (mode == 'bluetooth') {
      final adresse = '${c['adresse'] ?? ''}';
      if (adresse.isEmpty) throw ImpressionException('Adresse Bluetooth manquante.');
      if (PrinterManager.instance.currentStatusBT == BTStatus.connected) return;
      await libererEcran();
      await _autoriserImprimante();
      final ok = await PrinterManager.instance.connect(
        type: PrinterType.bluetooth,
        model: BluetoothPrinterInput(
          name: '${c['nom']}',
          address: adresse,
          isBle: c['ble'] == true,
          autoConnect: true,
        ),
      );
      if (!ok) throw ImpressionException('Connexion Bluetooth impossible. Vérifiez que l\'imprimante est allumée et appairée.');
      await reprendreEcran();
      return;
    }
    throw ImpressionException('Imprimante inconnue.');
  }

  Future<String?> verifier() async {
    final c = await choix();
    if (c == null) {
      return AppConfig.allowNoPrinter ? null : 'Choisissez l\'imprimante POS avec « Tester l\'imprimante ».';
    }
    try {
      await _connecter(c);
    } on ImpressionException catch (e) {
      return AppConfig.allowNoPrinter ? null : e.message;
    }
    if ('${c['mode']}' == 'sunmi') {
      final s = await _lireStatutSunmi();
      if (s == null) return null;
      if (s.contains('READY') || s.startsWith('WARN')) return null;
      if (s.contains('PAPER_OUT')) return 'Plus de papier : rechargez le rouleau.';
      if (s.contains('COVER')) return 'Capot de l\'imprimante ouvert.';
      if (s.contains('HOT')) return 'Imprimante en surchauffe : patientez.';
      return 'Imprimante indisponible ($s).';
    }
    return null;
  }

  Future<void> _texteSunmi(String t, {int taille = 22, bool gras = false, SunmiPrintAlign align = SunmiPrintAlign.CENTER}) =>
      SunmiPrinter.printText(t, style: SunmiTextStyle(fontSize: taille, bold: gras, align: align));

  Future<void> _logoSunmi() async {
    final data = await rootBundle.load('assets/branding/rakieta_logo_ticket.png');
    await SunmiPrinter.printImage(data.buffer.asUint8List(), align: SunmiPrintAlign.CENTER);
  }

  Future<Generator> _generateur(Map<String, dynamic> c) async {
    final papier = (c['papierMm'] as num?)?.toInt() == 80 ? PaperSize.mm80 : PaperSize.mm58;
    final profile = await CapabilityProfile.load();
    return Generator(papier, profile);
  }

  Future<List<int>> _logoEscPos(Generator g, Map<String, dynamic> c) async {
    final data = await rootBundle.load('assets/branding/rakieta_logo_ticket.png');
    final decoded = img.decodeImage(data.buffer.asUint8List());
    if (decoded == null) return [];
    final largeur = (c['papierMm'] as num?)?.toInt() == 80 ? 420 : 280;
    final reduit = img.copyResize(decoded, width: largeur);
    return g.image(reduit);
  }

  List<int> _ligne(Generator g, String texte, {PosStyles styles = const PosStyles()}) =>
      g.text(texteImprimante(texte), styles: styles);

  List<int> _lignesJustifiees(Generator g, List<String> lignes, {PosStyles styles = const PosStyles()}) {
    final bytes = <int>[];
    for (final ligne in lignes) {
      bytes.addAll(g.text(ligne, styles: styles));
    }
    return bytes;
  }

  int _papierMm(Map<String, dynamic> c) => (c['papierMm'] as num?)?.toInt() == 80 ? 80 : 58;

  List<String> _code128(String texte) {
    final propre = texte.replaceAll(RegExp(r'[^A-Za-z0-9\-]'), '');
    final charge = '{B${propre.isEmpty ? '0' : propre}';
    return charge.split('');
  }

  Future<void> _envoyer(Map<String, dynamic> c, List<int> bytes) async {
    await _connecter(c);
    final type = '${c['mode']}' == 'usb' ? PrinterType.usb : PrinterType.bluetooth;
    final ok = await PrinterManager.instance.send(type: type, bytes: bytes);
    if (!ok) throw ImpressionException('L\'imprimante n\'a pas reçu le ticket.');
  }

  Future<void> ticket({
    required Vente v,
    required Chargement ch,
    required String convoyeur,
    required String codeTerminal,
    bool duplicata = false,
  }) async {
    final souci = await verifier();
    if (souci != null) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException(souci);
    }
    final c = await choix();
    if (c == null) return;
    if ('${c['mode']}' == 'sunmi') {
      await _ticketSunmi(v: v, ch: ch, convoyeur: convoyeur, codeTerminal: codeTerminal, duplicata: duplicata);
      return;
    }
    final g = await _generateur(c);
    final h = DateFormat('dd/MM/yy HH:mm').format(v.venduLe);
    final largeur = colonnesTicket(_papierMm(c));
    final largeurDouble = colonnesTicket(_papierMm(c), largeur: PosTextSize.size2);
    const grand = PosStyles(bold: true, height: PosTextSize.size2, width: PosTextSize.size1);
    const titre = PosStyles(align: PosAlign.center, bold: true, height: PosTextSize.size2, width: PosTextSize.size2);
    final bytes = <int>[
      ...g.reset(),
      ...g.setGlobalCodeTable('CP1252'),
      ...await _logoEscPos(g, c),
      ..._lignesJustifiees(g, texteJustifie(ch.compagnie.toUpperCase(), largeurDouble), styles: titre),
      if (ch.compagnieContact.isNotEmpty)
        ..._lignesJustifiees(g, texteJustifie(ch.compagnieContact, largeur), styles: grand),
      ...g.hr(),
      ..._lignesJustifiees(g, texteJustifie('${ch.gareDepart} > ${v.libelle}', largeurDouble), styles: titre),
      ..._ligne(g, fcfa(v.prix).replaceAll('F', 'FCFA'), styles: const PosStyles(align: PosAlign.center, bold: true, height: PosTextSize.size2, width: PosTextSize.size2)),
      ...g.barcode(Barcode.code128(_code128(v.numero)), textPos: BarcodeText.below, height: 80),
      ..._lignesJustifiees(g, ligneDeuxColonnes('Client', AppConfig.clientDefaut, largeur), styles: grand),
      ..._lignesJustifiees(g, ligneDeuxColonnes('Vendu le', h, largeur), styles: grand),
      ..._lignesJustifiees(g, ligneDeuxColonnes('Départ', '${ch.heure} ${ch.codeProgr}', largeur), styles: grand),
      ..._lignesJustifiees(g, ligneDeuxColonnes('Convoyeur', convoyeur, largeur), styles: grand),
      ..._lignesJustifiees(g, ligneDeuxColonnes('Terminal', codeTerminal, largeur), styles: grand),
      if (duplicata) ..._ligne(g, 'DUPLICATA', styles: const PosStyles(align: PosAlign.center, bold: true, height: PosTextSize.size2)),
      ...g.feed(3),
      ...g.cut(),
    ];
    await _envoyer(c, bytes);
  }

  Future<void> _ticketSunmi({
    required Vente v,
    required Chargement ch,
    required String convoyeur,
    required String codeTerminal,
    bool duplicata = false,
  }) async {
    final h = DateFormat('dd/MM/yy HH:mm').format(v.venduLe);
    await _logoSunmi();
    await _texteSunmiJustifie(ch.compagnie.toUpperCase(), largeur: 16, taille: 32, gras: true);
    if (ch.compagnieContact.isNotEmpty) {
      await _texteSunmiJustifie(ch.compagnieContact, largeur: 24, taille: 26);
    }
    await SunmiPrinter.line();
    await _texteSunmiJustifie('${ch.gareDepart} > ${v.libelle}', largeur: 18, taille: 30, gras: true);
    await _texteSunmi(fcfa(v.prix).replaceAll('F', 'FCFA'), taille: 44, gras: true);
    await SunmiPrinter.printBarCode(
      v.numero,
      style: SunmiBarcodeStyle(
        type: SunmiBarcodeType.CODE128,
        size: 2,
        height: 70,
        textPos: SunmiBarcodeTextPos.TEXT_UNDER,
        align: SunmiPrintAlign.CENTER,
      ),
    );
    await _ligneSunmi('Client', AppConfig.clientDefaut);
    await _ligneSunmi('Vendu le', h);
    await _ligneSunmi('Départ', '${ch.heure} ${ch.codeProgr}');
    await _ligneSunmi('Convoyeur', convoyeur);
    await _ligneSunmi('Terminal', codeTerminal);
    if (duplicata) await _texteSunmi('DUPLICATA', taille: 28, gras: true);
    await SunmiPrinter.lineWrap(3);
  }

  Future<void> _texteSunmiJustifie(String texte, {required int largeur, int taille = 26, bool gras = false}) async {
    for (final ligne in texteJustifie(texte, largeur)) {
      await _texteSunmi(ligne, taille: taille, gras: gras, align: SunmiPrintAlign.LEFT);
    }
  }

  Future<void> _ligneSunmi(String gauche, String droite) => SunmiPrinter.printRow(cols: [
        SunmiColumn(text: gauche, width: 4, style: SunmiTextStyle(fontSize: 26, align: SunmiPrintAlign.LEFT)),
        SunmiColumn(text: droite, width: 8, style: SunmiTextStyle(fontSize: 26, align: SunmiPrintAlign.RIGHT)),
      ]);

  /// Premier essai : l'appelant doit avoir enregistré l'imprimante.
  Future<void> ticketTest(String codeTerminal) async {
    final souci = await verifier();
    if (souci != null) throw ImpressionException(souci);
    final c = await choix();
    if (c == null) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException('Choisissez l\'imprimante POS.');
    }
    if ('${c['mode']}' == 'sunmi') {
      await _logoSunmi();
      await _texteSunmi('TEST IMPRIMANTE', taille: 26, gras: true);
      await _texteSunmi('Rakieta Convoyeur', taille: 20);
      await _texteSunmi(codeTerminal.isEmpty ? 'Terminal non encore activé' : 'Terminal $codeTerminal', taille: 18);
      await SunmiPrinter.lineWrap(3);
      return;
    }
    final g = await _generateur(c);
    final bytes = <int>[
      ...g.reset(),
      ...g.setGlobalCodeTable('CP1252'),
      ...await _logoEscPos(g, c),
      ..._ligne(g, 'TEST IMPRIMANTE', styles: const PosStyles(align: PosAlign.center, bold: true, height: PosTextSize.size2, width: PosTextSize.size2)),
      ..._ligne(g, 'Rakieta Convoyeur', styles: const PosStyles(align: PosAlign.center)),
      ..._ligne(g, '${c['nom']}', styles: const PosStyles(align: PosAlign.center)),
      ..._ligne(g, codeTerminal.isEmpty ? 'Terminal non encore activé' : 'Terminal $codeTerminal', styles: const PosStyles(align: PosAlign.center)),
      ...g.feed(3),
      ...g.cut(),
    ];
    await _envoyer(c, bytes);
  }

  Future<void> bonArret({
    required Map<String, dynamic> arret,
    required String convoyeur,
    required String codeTerminal,
  }) async {
    final souci = await verifier();
    if (souci != null) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException(souci);
    }
    final c = await choix();
    if (c == null) return;
    if ('${c['mode']}' == 'sunmi') {
      await _bonSunmi(arret: arret, convoyeur: convoyeur, codeTerminal: codeTerminal);
      return;
    }
    final g = await _generateur(c);
    final bytes = <int>[
      ...g.reset(),
      ...g.setGlobalCodeTable('CP1252'),
      ...await _logoEscPos(g, c),
      ..._ligne(g, 'BON D\'ARRET CONVOYEUR', styles: const PosStyles(align: PosAlign.center, bold: true)),
      ..._ligne(g, 'N° ${arret['id_arret']}', styles: const PosStyles(align: PosAlign.center, bold: true)),
      ...g.hr(),
      ..._ligne(g, 'Convoyeur : $convoyeur'),
      ..._ligne(g, 'Terminal : $codeTerminal'),
      ..._ligne(g, 'Départ : ${arret['code_progr']}'),
      ..._ligne(g, 'Ligne : ${arret['ligne'] ?? ''}'),
      ..._ligne(g, 'Arrêté le : ${arret['arrete_le']}'),
      ...g.hr(),
    ];
    for (final l in (arret['lignes'] as List? ?? const [])) {
      final m = Map<String, dynamic>.from(l as Map);
      bytes.addAll(g.row([
        PosColumn(text: texteImprimante('${m['destination']}'), width: 6),
        PosColumn(text: texteImprimante('${m['nb']}'), width: 2, styles: const PosStyles(align: PosAlign.right)),
        PosColumn(text: texteImprimante(fcfa(m['total'] as num)), width: 4, styles: const PosStyles(align: PosAlign.right)),
      ]));
    }
    bytes.addAll(g.hr());
    bytes.addAll(_ligne(g, '${arret['nb_tickets']} tickets', styles: const PosStyles(align: PosAlign.center, bold: true)));
    bytes.addAll(_ligne(g, 'TOTAL ${fcfa(arret['montant_du'] as num)}', styles: const PosStyles(align: PosAlign.center, bold: true, height: PosTextSize.size2, width: PosTextSize.size2)));
    bytes.addAll(_ligne(g, 'À remettre au chef guichet', styles: const PosStyles(align: PosAlign.center)));
    bytes.addAll(g.feed(4));
    bytes.addAll(g.cut());
    await _envoyer(c, bytes);
  }

  Future<void> _bonSunmi({
    required Map<String, dynamic> arret,
    required String convoyeur,
    required String codeTerminal,
  }) async {
    await _logoSunmi();
    await _texteSunmi('BON D\'ARRET CONVOYEUR', taille: 24, gras: true);
    await _texteSunmi('N° ${arret['id_arret']}', taille: 22, gras: true);
    await SunmiPrinter.line();
    await _texteSunmi('Convoyeur : $convoyeur', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texteSunmi('Terminal : $codeTerminal', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texteSunmi('Départ : ${arret['code_progr']}', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texteSunmi('Ligne : ${arret['ligne'] ?? ''}', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texteSunmi('Arrêté le : ${arret['arrete_le']}', taille: 20, align: SunmiPrintAlign.LEFT);
    await SunmiPrinter.line();
    for (final l in (arret['lignes'] as List? ?? const [])) {
      final m = Map<String, dynamic>.from(l as Map);
      await SunmiPrinter.printRow(cols: [
        SunmiColumn(text: '${m['destination']}', width: 6, style: SunmiTextStyle(fontSize: 20)),
        SunmiColumn(text: '${m['nb']}', width: 2, style: SunmiTextStyle(fontSize: 20, align: SunmiPrintAlign.RIGHT)),
        SunmiColumn(text: fcfa(m['total'] as num), width: 4, style: SunmiTextStyle(fontSize: 20, align: SunmiPrintAlign.RIGHT)),
      ]);
    }
    await SunmiPrinter.line();
    await _texteSunmi('${arret['nb_tickets']} tickets', taille: 22, gras: true);
    await _texteSunmi('TOTAL ${fcfa(arret['montant_du'] as num)}', taille: 30, gras: true);
    await _texteSunmi('À remettre au chef guichet', taille: 18);
    await SunmiPrinter.lineWrap(4);
  }
}
