import 'package:bagage_mobile/format.dart';
import 'package:bagage_mobile/models.dart';
import 'package:bagage_mobile/screens/accueil_screen.dart';
import 'package:bagage_mobile/theme.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() async {
    await initializeDateFormatting('fr_FR');
  });

  test('recette formatée comme le guichet', () {
    expect(fcfa(0), '0 F');
    expect(fcfa(12500), contains('12'));
    expect(fcfa(12500), contains('500'));
    expect(fcfa(12500), endsWith(' F'));
  });

  test('une gare et une sous-gare se choisissent seules', () {
    final une = gareUnique([
      GareBagage(
        idengare: 'BOB1',
        garenom: 'Bobo',
        roleattribut: 9,
        sousgares: [SousGare(idsousgare: 3, nomsousgare: 'Marche')],
      ),
    ]);
    expect(une?.idengare, 'BOB1');
    expect(une?.idsousgare, 3);

    expect(
      gareUnique([
        GareBagage(
          idengare: 'BOB1',
          garenom: 'Bobo',
          roleattribut: 9,
          sousgares: [
            SousGare(idsousgare: 3, nomsousgare: 'Marche'),
            SousGare(idsousgare: 4, nomsousgare: 'Gare'),
          ],
        ),
      ]),
      isNull,
    );
  });

  test('accueil bloqué : motif jours précédents', () {
    final a = AccueilBagage.fromJson({
      'agent': {'nom': 'Awa Traore'},
      'terminal': {'code': 'B001'},
      'gare': {'garenom': 'Bobo', 'nomsousgare': 'Marche'},
      'recette_bagage': 12500,
      'jours_precedents_non_arretes': true,
      'facturation_autorisee': false,
      'arret': {'reason': '', 'warnings': []},
    });
    expect(a.facturationAutorisee, isFalse);
    expect(a.motifBlocage, 'Des bagages des jours précédents ne sont pas arrêtés.');
    expect(a.recette, 12500);
  });

  testWidgets('facturation bloquée : Facturer fermé, le reste ouvert', (tester) async {
    var facturer = 0;
    var compte = 0;
    tester.view.physicalSize = const Size(800, 1600);
    tester.view.devicePixelRatio = 1;
    addTearDown(tester.view.resetPhysicalSize);
    addTearDown(tester.view.resetDevicePixelRatio);
    await tester.pumpWidget(MaterialApp(
      theme: themeBagage(),
      home: Scaffold(
        body: AccueilVue(
          accueil: AccueilBagage(
            nomAgent: 'Awa Traore',
            codeTerminal: 'B001',
            garenom: 'Bobo',
            nomsousgare: 'Marche',
            recette: 12500,
            facturationAutorisee: false,
            motifBlocage: 'Des bagages des jours précédents ne sont pas arrêtés.',
            alertes: const [],
          ),
          onFacturer: () => facturer++,
          onEnvois: () {},
          onBordereaux: () {},
          onCompte: () => compte++,
        ),
      ),
    ));

    expect(find.text('RECETTE BAGAGE'), findsOneWidget);
    expect(find.text(fcfa(12500)), findsOneWidget);
    expect(find.text('Des bagages des jours précédents ne sont pas arrêtés.'), findsOneWidget);

    FilledButton bouton(String libelle) => tester.widget<FilledButton>(find.ancestor(
          of: find.text(libelle),
          matching: find.byType(FilledButton),
        ));

    expect(bouton('Facturer').onPressed, isNull);
    expect(find.text('Facturer'), findsOneWidget);
    expect(bouton('Envois').onPressed, isNotNull);
    expect(bouton('Bordereaux').onPressed, isNotNull);
    expect(bouton('Compte').onPressed, isNotNull);

    await tester.tap(find.text('Compte'));
    await tester.pump();
    await tester.tap(find.text('Facturer'));
    await tester.pump();
    expect(compte, 1);
    expect(facturer, 0);
  });
}
