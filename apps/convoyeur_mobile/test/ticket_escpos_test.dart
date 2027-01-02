import 'dart:convert';

import 'package:esc_pos_utils_plus/esc_pos_utils_plus.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:image/image.dart' as img;
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:convoyeur_mobile/config.dart';
import 'package:convoyeur_mobile/models.dart';
import 'package:convoyeur_mobile/services/printer.dart';

void main() {
  TestWidgetsFlutterBinding.ensureInitialized();

  test('ticket de vente 2500 se génère sans Invalid argument', () async {
    await initializeDateFormatting('fr_FR');
    final prix = fcfa(2500).replaceAll('F', 'FCFA');
    expect(prix.contains('\u202F') || prix.contains('\u00A0'), isTrue);

    final profile = await CapabilityProfile.load();
    final g = Generator(PaperSize.mm58, profile);
    final data = await rootBundle.load('assets/branding/rakieta_logo_ticket.png');
    final decoded = img.decodeImage(data.buffer.asUint8List());
    expect(decoded, isNotNull);
    final reduit = img.copyResize(decoded!, width: 280);

    List<int> ligne(String texte) => g.text(texteImprimante(texte), styles: const PosStyles(align: PosAlign.center));

    final numero = 'M261230CV0001';
    final propre = numero.replaceAll(RegExp(r'[^A-Za-z0-9\-]'), '');
    final bytes = <int>[
      ...g.reset(),
      ...g.setGlobalCodeTable('CP1252'),
      ...g.image(reduit),
      ...ligne('RAKIETA'.toUpperCase()),
      ...g.hr(),
      ...ligne('OUAGA > BOBO'),
      ...ligne(prix),
      ...g.barcode(Barcode.code128('{B$propre'.split('')), textPos: BarcodeText.below),
      ...ligne('${AppConfig.clientDefaut} - ${DateFormat('dd/MM/yy HH:mm').format(DateTime(2026, 12, 30, 13, 20))}'),
      ...ligne('Départ 08:00 PROG1'),
      ...ligne('Conv. Koné (CV01)'),
      ...g.feed(3),
      ...g.cut(),
    ];
    expect(bytes, isNotEmpty);
    expect(() => latin1.encode(texteImprimante(prix)), returnsNormally);

    final justifie = texteJustifie('OUAGA vers BOBO via Dedougou', 32);
    expect(justifie, isNotEmpty);
    expect(justifie.every((l) => l.length == 32), isTrue);
    expect(texteJustifie('RAKIETA TRANSPORT', 32).single.length, 32);
    final colonnes = ligneDeuxColonnes('Client', 'PARTICULIER', 32);
    expect(colonnes.single.length, 32);
    expect(colonnes.single.startsWith('Client'), isTrue);
    expect(colonnes.single.endsWith('PARTICULIER'), isTrue);
    expect(colonnesTicket(58), 32);
    expect(colonnesTicket(58, largeur: PosTextSize.size2), 16);
  });

  test('prix brut 2500 casse latin1 comme sur le terminal', () async {
    await initializeDateFormatting('fr_FR');
    final prix = fcfa(2500).replaceAll('F', 'FCFA');
    expect(
      () => latin1.encode(prix),
      throwsA(predicate((e) => '$e'.contains('Invalid argument (string)'))),
    );
  });
}
