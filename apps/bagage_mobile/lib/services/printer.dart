import 'package:flutter/services.dart';
import 'package:sunmi_printer_plus/sunmi_printer_plus.dart';

import '../config.dart';
import '../format.dart';

class ImpressionException implements Exception {
  ImpressionException(this.message);

  final String message;

  @override
  String toString() => message;
}

/// Imprimante thermique intégrée, papier 57 mm, hauteur libre.
class TicketPrinter {
  Future<String?> _statut() async {
    try {
      final s = await SunmiConfig.getStatus();
      return (s == null || s.isEmpty) ? null : s;
    } catch (_) {
      return null;
    }
  }

  Future<bool> disponible() async => (await _statut()) != null;

  Future<String?> verifier() async {
    final s = await _statut();
    if (s == null) {
      return AppConfig.allowNoPrinter ? null : 'Imprimante introuvable sur ce terminal.';
    }
    if (s.contains('READY') || s.startsWith('WARN')) return null;
    if (s.contains('PAPER_OUT')) return 'Plus de papier : rechargez le rouleau.';
    if (s.contains('COVER')) return 'Capot de l\'imprimante ouvert.';
    if (s.contains('HOT')) return 'Imprimante en surchauffe : patientez.';
    return 'Imprimante indisponible ($s).';
  }

  Future<void> _texte(String t, {int taille = 22, bool gras = false, SunmiPrintAlign align = SunmiPrintAlign.CENTER}) =>
      SunmiPrinter.printText(t, style: SunmiTextStyle(fontSize: taille, bold: gras, align: align));

  Future<void> _logo() async {
    final data = await rootBundle.load('assets/branding/rakieta_logo_ticket.png');
    await SunmiPrinter.printImage(data.buffer.asUint8List(), align: SunmiPrintAlign.CENTER);
  }

  Future<void> recu(Map<String, dynamic> r, {bool duplicata = false}) async {
    final souci = await verifier();
    if (souci != null) throw ImpressionException(souci);
    if (!await disponible()) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException('Imprimante introuvable sur ce terminal.');
    }
    await _logo();
    if ('${r['compagnie'] ?? ''}'.isNotEmpty) {
      await _texte('${r['compagnie']}'.toUpperCase(), taille: 24, gras: true);
    }
    await SunmiPrinter.line();
    await _texte('Reçu N° ${r['recu']}', taille: 26, gras: true);
    await _texte('${r['depart'] ?? ''} ${r['sousgare'] ?? ''} > ${r['arrivee'] ?? ''} ${r['quartier'] ?? ''}', taille: 22, gras: true);
    await _texte('Contact ${r['contact'] ?? ''}', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texte('Client ${r['nom_client'] ?? ''} ${r['prenom_client'] ?? ''}', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texte('${r['nombre'] ?? ''} bagage(s) (${r['types'] ?? ''})', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texte('Contenu : ${r['contenu'] ?? ''}', taille: 20, align: SunmiPrintAlign.LEFT);
    await _texte('Valeur ${fcfa((r['valeur'] as num?) ?? 0)}', taille: 20, align: SunmiPrintAlign.LEFT);
    if (((r['prix'] as num?) ?? 0) > 0) {
      await _texte(fcfa(r['prix'] as num), taille: 32, gras: true);
    } else {
      await _texte('NON FACTURE', taille: 24, gras: true);
    }
    await _texte('Facturé le ${r['date_create'] ?? ''}', taille: 18);
    await _texte('Code ${r['codebag'] ?? ''}  ${r['username'] ?? ''}', taille: 18);
    if ('${r['id_bagage'] ?? ''}'.isNotEmpty) {
      await SunmiPrinter.printBarCode(
        '${r['id_bagage']}',
        style: SunmiBarcodeStyle(
          type: SunmiBarcodeType.CODE128,
          size: 2,
          height: 50,
          textPos: SunmiBarcodeTextPos.TEXT_UNDER,
          align: SunmiPrintAlign.CENTER,
        ),
      );
    }
    await _texte('Surveillez vos bagages. Bon voyage.', taille: 18);
    if (duplicata) await _texte('DUPLICATA', taille: 20, gras: true);
    await SunmiPrinter.lineWrap(3);
  }

  Future<void> rapportEpson(Map<String, dynamic> r) async {
    final souci = await verifier();
    if (souci != null) throw ImpressionException(souci);
    if (!await disponible()) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException('Imprimante introuvable sur ce terminal.');
    }
    await _logo();
    await _texte('${r['date'] ?? ''}  ${r['agent'] ?? ''}', taille: 20, gras: true);
    await _texte('Rapport : ${r['compagnie'] ?? ''}', taille: 22, gras: true);
    await SunmiPrinter.line();
    final lignes = ((r['lignes'] as List?) ?? const []);
    if (lignes.isEmpty) {
      await _texte('Aucun bagage arrêté pour cette compagnie.', taille: 18);
    }
    for (final brut in lignes) {
      final l = Map<String, dynamic>.from(brut as Map);
      await _texte('${l['ligne'] ?? ''}', taille: 20, gras: true, align: SunmiPrintAlign.LEFT);
      await _texte(
        '${l['nombre'] ?? 0} x ${fcfa((l['prix'] as num?) ?? 0)} = ${fcfa((l['montant'] as num?) ?? 0)}',
        taille: 18,
        align: SunmiPrintAlign.LEFT,
      );
    }
    await SunmiPrinter.line();
    await _texte('Recette totale ${fcfa((r['total'] as num?) ?? 0)}', taille: 24, gras: true);
    await SunmiPrinter.lineWrap(3);
  }

  Future<void> ticketTest(String codeTerminal) async {
    final souci = await verifier();
    if (souci != null) throw ImpressionException(souci);
    if (!await disponible()) {
      if (AppConfig.allowNoPrinter) return;
      throw ImpressionException('Imprimante introuvable sur ce terminal.');
    }
    await _logo();
    await _texte('TEST IMPRIMANTE', taille: 26, gras: true);
    await _texte('Rakieta Bagage', taille: 20);
    await _texte(codeTerminal.isEmpty ? 'Terminal bagage' : 'Terminal $codeTerminal', taille: 18);
    await SunmiPrinter.lineWrap(3);
  }
}
