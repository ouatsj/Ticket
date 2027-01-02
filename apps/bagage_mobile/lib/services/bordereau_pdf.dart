import 'dart:typed_data';

import 'package:pdf/pdf.dart';
import 'package:pdf/widgets.dart' as pw;
import 'package:printing/printing.dart';

import '../format.dart';

/// Bordereau d'envoi : A4 paysage, même colonnes que l'impression web.
Future<Uint8List> construireBordereauPdf(Map<String, dynamic> bordereau) async {
  final doc = pw.Document();
  final lignes = ((bordereau['lignes'] as List?) ?? const [])
      .map((e) => Map<String, dynamic>.from(e as Map))
      .toList();
  final titre = '${bordereau['titre'] ?? 'SUIVI BAGAGES'}';
  final depart = '${bordereau['depart'] ?? ''}'.trim();
  final agent = '${bordereau['agent'] ?? ''}'.trim();
  final convoyeur = '${bordereau['convoyeur'] ?? ''}'.trim();
  final total = (bordereau['total'] as num?) ?? 0;

  doc.addPage(
    pw.MultiPage(
      pageFormat: PdfPageFormat.a4.landscape,
      margin: const pw.EdgeInsets.all(28),
      build: (context) => [
        pw.Text(titre, textAlign: pw.TextAlign.center, style: pw.TextStyle(fontSize: 16, fontWeight: pw.FontWeight.bold)),
        if (depart.isNotEmpty) ...[
          pw.SizedBox(height: 6),
          pw.Text('Départ : $depart', textAlign: pw.TextAlign.center, style: const pw.TextStyle(fontSize: 13)),
        ],
        pw.SizedBox(height: 12),
        pw.TableHelper.fromTextArray(
          headers: const ['Num bagage', 'Code', 'Quantité / désignation', 'Destinataire / contact', 'Montant', 'Dest. finale'],
          data: [
            for (final l in lignes)
              [
                '${l['num'] ?? ''}',
                '${l['code'] ?? ''}',
                '${l['designation'] ?? ''}',
                '${l['destinataire'] ?? ''}',
                fcfa((l['montant'] as num?) ?? 0),
                '${l['dest'] ?? ''}',
              ],
          ],
          headerStyle: pw.TextStyle(fontWeight: pw.FontWeight.bold, fontSize: 10),
          cellStyle: const pw.TextStyle(fontSize: 10),
          cellAlignment: pw.Alignment.centerLeft,
          headerDecoration: const pw.BoxDecoration(color: PdfColors.grey300),
          cellAlignments: {4: pw.Alignment.centerRight},
        ),
        pw.SizedBox(height: 8),
        pw.Align(
          alignment: pw.Alignment.centerRight,
          child: pw.Text('Total : ${fcfa(total)}', style: pw.TextStyle(fontSize: 12, fontWeight: pw.FontWeight.bold)),
        ),
        pw.SizedBox(height: 28),
        pw.Row(
          mainAxisAlignment: pw.MainAxisAlignment.spaceBetween,
          children: [
            _signature('Agent', agent),
            _signature('Convoyeur', convoyeur),
          ],
        ),
      ],
    ),
  );

  return doc.save();
}

pw.Widget _signature(String role, String nom) {
  return pw.SizedBox(
    width: 240,
    child: pw.Column(
      crossAxisAlignment: pw.CrossAxisAlignment.start,
      children: [
        pw.Text(role, style: pw.TextStyle(fontWeight: pw.FontWeight.bold)),
        if (nom.isNotEmpty) pw.Text(nom),
        pw.SizedBox(height: 28),
        pw.Container(height: 1, color: PdfColors.grey800),
      ],
    ),
  );
}

Future<void> imprimerBordereau(Map<String, dynamic> bordereau) async {
  final bytes = await construireBordereauPdf(bordereau);
  await Printing.layoutPdf(
    name: 'bordereau-${bordereau['id'] ?? ''}',
    format: PdfPageFormat.a4.landscape,
    onLayout: (_) async => bytes,
  );
}
