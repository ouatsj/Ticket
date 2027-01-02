import 'package:flutter/foundation.dart';

import '../models.dart';
import 'api_client.dart';
import 'printer.dart';
import 'secure_store.dart';

enum Phase { demarrage, connexion, gare, accueil }

class AppState extends ChangeNotifier {
  AppState({ApiClient? api, SecureStore? store, TicketPrinter? printer})
      : api = api ?? ApiClient(),
        store = store ?? SecureStore(),
        printer = printer ?? TicketPrinter();

  final ApiClient api;
  final SecureStore store;
  final TicketPrinter printer;

  Phase phase = Phase.demarrage;
  String? erreurDemarrage;
  bool reseauDemarrage = false;
  String deviceId = '';
  Map<String, dynamic> profil = {};
  List<GareBagage> gares = [];
  AccueilBagage? accueil;

  String get nom => '${profil['nom'] ?? accueil?.nomAgent ?? ''}';
  String get codeTerminal => '${profil['code_terminal'] ?? accueil?.codeTerminal ?? ''}';

  Future<void> demarrer() async {
    erreurDemarrage = null;
    reseauDemarrage = false;
    phase = Phase.demarrage;
    notifyListeners();
    try {
      deviceId = await store.deviceId();
      api.jeton = await store.jeton();
      profil = await store.profil() ?? {};
      if (api.jeton == null || api.jeton!.isEmpty) {
        phase = Phase.connexion;
        notifyListeners();
        return;
      }
      await _reprendreSession();
    } on ApiException catch (e) {
      if (e.reseau) {
        reseauDemarrage = true;
        erreurDemarrage = e.message;
      } else if (e.status == 401) {
        await sessionExpiree();
        return;
      } else {
        erreurDemarrage = e.message;
      }
    } catch (e) {
      erreurDemarrage = 'Démarrage impossible : $e';
    }
    notifyListeners();
  }

  Future<void> _reprendreSession() async {
    try {
      final r = await api.accueil();
      accueil = AccueilBagage.fromJson(r);
      phase = Phase.accueil;
    } on ApiException catch (e) {
      if (e.status == 409 && e.code == 'gare_requise') {
        await chargerGares();
        phase = Phase.gare;
        return;
      }
      rethrow;
    }
  }

  Future<void> connecter(String username, String motDePasse) async {
    final r = await api.login(username, motDePasse, deviceId);
    final agent = Map<String, dynamic>.from(r['agent'] as Map);
    profil = {
      'nom': agent['nom'],
      'username': agent['username'],
      'code_terminal': (r['terminal'] as Map)['code'],
    };
    api.jeton = '${r['jeton']}';
    await store.enregistrerSession(api.jeton!, profil);
    gares = garesDepuisJson(r['gares']);
    accueil = null;
    final unique = gareUnique(gares);
    if (unique != null) {
      await api.choisirGare(unique.idengare, unique.idsousgare);
      await rafraichirAccueil();
      return;
    }
    phase = Phase.gare;
    notifyListeners();
  }

  Future<void> chargerGares() async {
    final r = await api.gares();
    gares = garesDepuisJson(r['gares']);
  }

  Future<void> choisirGare(String idengare, int idsousgare) async {
    await enLigne(() => api.choisirGare(idengare, idsousgare));
    await rafraichirAccueil();
  }

  Future<void> ouvrirChoixGare() async {
    await enLigne(chargerGares);
    phase = Phase.gare;
    notifyListeners();
  }

  Future<void> rafraichirAccueil() async {
    final r = await enLigne(() => api.accueil());
    accueil = AccueilBagage.fromJson(r);
    phase = Phase.accueil;
    notifyListeners();
  }

  Future<void> sessionExpiree() async {
    api.jeton = null;
    await store.effacerSession();
    profil = {};
    gares = [];
    accueil = null;
    phase = Phase.connexion;
    notifyListeners();
  }

  Future<void> deconnecter() async {
    try {
      await api.deconnexion();
    } catch (_) {}
    await sessionExpiree();
  }

  /// Impression après enregistrement. Un échec n'annule pas le bagage.
  Future<String?> imprimerRecu(Map<String, dynamic> recu, {bool duplicata = false}) async {
    try {
      await printer.recu(recu, duplicata: duplicata);
      return null;
    } catch (e) {
      return 'Bagage ${recu['recu'] ?? ''} enregistré. Impression impossible : $e';
    }
  }

  Future<T> enLigne<T>(Future<T> Function() appel) async {
    try {
      return await appel();
    } on ApiException catch (e) {
      if (e.status == 401) {
        await sessionExpiree();
      }
      rethrow;
    }
  }
}
