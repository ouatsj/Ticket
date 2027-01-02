import 'dart:convert';

import 'package:convoyeur_mobile/models.dart';
import 'package:convoyeur_mobile/services/printer.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  test('montant ticket imprimable en latin1', () async {
    await initializeDateFormatting('fr_FR');
    final brut = fcfa(2500).replaceAll('F', 'FCFA');
    expect(() => latin1.encode(brut), throwsArgumentError);
    final propre = texteImprimante(brut);
    expect(propre, '2 500 FCFA');
    expect(latin1.encode(propre), isNotEmpty);
    expect(texteImprimante('Départ OUAGA'), 'Départ OUAGA');
  });

  test('récapitulatif par destination', () {
    final now = DateTime(2026, 12, 27, 7);
    Vente v(String lib, double prix, String n) => Vente(
          uuid: n,
          numero: n,
          idChargement: 1,
          destination: 'terminus~X',
          libelle: lib,
          type: 'terminus',
          prix: prix,
          venduLe: now,
        );
    final r = recapVentes([v('BOBO', 2000, 'a'), v('BOBO', 2000, 'b'), v('DISSIN', 4000, 'c')]);
    expect(r.length, 2);
    expect(r.first.nb, 2);
    expect(r.first.total, 4000);
  });

  test('heure de départ déjà passée', () {
    final now = DateTime(2026, 12, 30, 14, 35);
    expect(heureDepartPassee('14:34', now), isTrue);
    expect(heureDepartPassee('14:35', now), isFalse);
    expect(heureDepartPassee('14:36', now), isFalse);
    expect(heureDepartPassee('04:50:00', now), isTrue);
    expect(heureDepartPassee('', now), isFalse);
  });

  test('plafond horaire du chargement', () {
    final ch = Chargement(
      idChargement: 1,
      paquet: {'code_progr': 'P', 'plafond_heures': 24, 'plafond_tickets': 300, 'destinations': []},
      chargeLe: DateTime(2026, 12, 27, 6),
      statut: 'ouvert',
    );
    expect(ch.expireLe, DateTime(2026, 12, 28, 6));
    expect(ch.plafondTickets, 300);
  });
}
