import 'package:flutter/foundation.dart';

import '../models.dart';
import 'api_client.dart';
import 'local_db.dart';
import 'printer.dart';
import 'secure_store.dart';

enum Phase { demarrage, connexion, motDePasse, accueil, vente }

class VenteRefusee implements Exception {
  VenteRefusee(this.message);

  final String message;

  @override
  String toString() => message;
}

class ResultatSynchro {
  int acceptes = 0;
  int doublons = 0;
  int rejetes = 0;
  final List<String> motifs = [];
}

class AppState extends ChangeNotifier {
  AppState({ApiClient? api, SecureStore? store, LocalDb? db, TicketPrinter? printer})
      : this._(api ?? ApiClient(), store ?? SecureStore(), db ?? LocalDb(), printer);

  AppState._(this.api, this.store, this.db, TicketPrinter? printer)
      : printer = printer ?? TicketPrinter(store: store);

  final ApiClient api;
  final SecureStore store;
  final LocalDb db;
  final TicketPrinter printer;

  Phase phase = Phase.demarrage;
  String? erreurDemarrage;
  String deviceId = '';
  Map<String, dynamic> profil = {};
  Chargement? chargement;
  List<Vente> ventes = [];

  String get nom => '${profil['nom'] ?? ''}';
  String get telephone => '${profil['telephone'] ?? ''}';
  String get codeTerminal => '${profil['code_terminal'] ?? ''}';

  Future<void> demarrer() async {
    try {
      deviceId = await store.deviceId();
      await db.ouvrir(await store.cleBase());
      api.jeton = await store.jeton();
      profil = await store.profil() ?? {};
      chargement = await db.chargementOuvert();
      if (chargement != null) {
        await rechargerVentes();
        phase = Phase.vente;
      } else if (api.jeton == null) {
        phase = Phase.connexion;
      } else {
        phase = profil['mdp_a_changer'] == true ? Phase.motDePasse : Phase.accueil;
      }
    } catch (e) {
      erreurDemarrage = 'Démarrage impossible : $e';
    }
    notifyListeners();
  }

  Future<void> rechargerVentes() async {
    ventes = chargement == null ? [] : await db.ventes(chargement!.idChargement);
  }

  // ------------------------------------------------------------------
  // Session
  // ------------------------------------------------------------------

  Future<void> connecter(String telephone, String motDePasse) async {
    final r = await api.login(telephone, motDePasse, deviceId);
    final conv = Map<String, dynamic>.from(r['convoyeur'] as Map);
    profil = {
      'nom': conv['nom'],
      'telephone': conv['telephone'],
      'mdp_a_changer': conv['mdp_a_changer'] == true,
      'code_terminal': (r['terminal'] as Map)['code'],
    };
    api.jeton = '${r['jeton']}';
    await store.enregistrerSession(api.jeton!, profil);
    phase = profil['mdp_a_changer'] == true
        ? Phase.motDePasse
        : (chargement != null ? Phase.vente : Phase.accueil);
    notifyListeners();
  }

  Future<void> changerMotDePasse(String ancien, String nouveau, String confirmation) async {
    await api.changerMotDePasse(ancien, nouveau, confirmation);
    profil['mdp_a_changer'] = false;
    await store.majProfil(profil);
    phase = chargement != null ? Phase.vente : Phase.accueil;
    notifyListeners();
  }

  /// Jeton refusé par le serveur : retour à la connexion, les ventes locales restent sur le terminal.
  Future<void> sessionExpiree() async {
    api.jeton = null;
    await store.effacerSession();
    phase = Phase.connexion;
    notifyListeners();
  }

  Future<void> deconnecter() async {
    if (chargement != null) {
      throw VenteRefusee('Faites votre arrêt de compte avant de vous déconnecter.');
    }
    try {
      await api.deconnexion();
    } catch (_) {}
    api.jeton = null;
    await store.effacerSession();
    profil = {};
    phase = Phase.connexion;
    notifyListeners();
  }

  Future<void> rafraichirJeton() async {
    try {
      final r = await api.refresh();
      api.jeton = '${r['jeton']}';
      await store.majJeton(api.jeton!);
    } catch (_) {}
  }

  /// Appelle l'API ; un jeton expiré ramène à la connexion.
  Future<T> enLigne<T>(Future<T> Function() appel) async {
    try {
      return await appel();
    } on ApiException catch (e) {
      if (e.status == 401) {
        await sessionExpiree();
      } else if (e.code == 'mdp_a_changer') {
        profil['mdp_a_changer'] = true;
        await store.majProfil(profil);
        phase = Phase.motDePasse;
        notifyListeners();
      }
      rethrow;
    }
  }

  // ------------------------------------------------------------------
  // Départ et ventes hors ligne
  // ------------------------------------------------------------------

  Future<void> chargerDepart(String codeProgr) async {
    final r = await enLigne(() => api.chargerDepart(codeProgr));
    await db.enregistrerChargement(Map<String, dynamic>.from(r['chargement'] as Map));
    chargement = await db.chargementOuvert();
    await rechargerVentes();
    phase = Phase.vente;
    notifyListeners();
  }

  /// Départ chargé par erreur : abandonné tant qu'aucun ticket n'est vendu.
  Future<void> abandonnerDepart() async {
    final ch = chargement;
    if (ch == null) return;
    if (ventes.isNotEmpty) {
      throw VenteRefusee('Des tickets sont déjà vendus : faites l\'arrêt de compte.');
    }
    await db.cloreChargement(ch.idChargement, null);
    chargement = null;
    ventes = [];
    phase = Phase.accueil;
    notifyListeners();
  }

  int get nbVendus => ventes.length;
  double get totalVendu => ventes.fold(0, (s, v) => s + v.prix);

  /// Message d'avertissement à 90 % d'un seuil, null sinon.
  String? get alertePlafond {
    final ch = chargement;
    if (ch == null) return null;
    final restants = ch.plafondTickets - nbVendus;
    final minutes = ch.expireLe.difference(DateTime.now()).inMinutes;
    if (restants <= 0 || minutes <= 0) return 'Plafond atteint : passez en ligne et faites votre arrêt.';
    if (nbVendus >= ch.plafondTickets * 0.9) return 'Plus que $restants ticket(s) avant le plafond.';
    if (minutes <= ch.plafondHeures * 60 * 0.1) return 'Vente bloquée dans $minutes min (durée maximale du chargement).';
    return null;
  }

  Future<Vente> vendre(Destination d) async {
    final ch = chargement;
    if (ch == null) throw VenteRefusee('Aucun départ chargé.');
    if (nbVendus >= ch.plafondTickets) {
      throw VenteRefusee('Plafond de ${ch.plafondTickets} tickets atteint : passez en ligne et faites votre arrêt.');
    }
    if (DateTime.now().isAfter(ch.expireLe)) {
      throw VenteRefusee('Chargement trop ancien (${ch.plafondHeures} h) : passez en ligne et faites votre arrêt.');
    }
    final err = await printer.verifier();
    if (err != null) throw VenteRefusee(err);

    final v = await db.vendre(ch, d, codeTerminal);
    ventes = [...ventes, v];
    notifyListeners();
    try {
      await printer.ticket(v: v, ch: ch, convoyeur: nom, codeTerminal: codeTerminal);
    } catch (e) {
      throw VenteRefusee('Ticket ${v.numero} enregistré mais non imprimé ($e). Utilisez « Réimprimer ».');
    }
    return v;
  }

  /// Seul le dernier ticket du départ peut être réimprimé depuis le terminal.
  Future<void> reimprimerDernier() async {
    final ch = chargement;
    if (ch == null) return;
    final v = await db.derniereVente(ch.idChargement);
    if (v == null) throw VenteRefusee('Aucun ticket à réimprimer.');
    if (v.synchro != 0) throw VenteRefusee('Ticket déjà envoyé : la réimpression passe par le chef guichet.');
    final err = await printer.verifier();
    if (err != null) throw VenteRefusee(err);
    await db.noterReimpression(v.uuid);
    await printer.ticket(v: v, ch: ch, convoyeur: nom, codeTerminal: codeTerminal, duplicata: true);
    await rechargerVentes();
    notifyListeners();
  }

  // ------------------------------------------------------------------
  // Retour en ligne et arrêt
  // ------------------------------------------------------------------

  Future<ResultatSynchro> synchroniser(int idChargement) async {
    final res = ResultatSynchro();
    while (true) {
      final lot = (await db.aEnvoyer(idChargement)).take(200).toList();
      if (lot.isEmpty) break;
      final r = await enLigne(() => api.envoyerVentes(lot.map((v) => v.toApi()).toList()));
      var traites = 0;
      for (final x in (r['resultats'] as List? ?? const [])) {
        final m = Map<String, dynamic>.from(x as Map);
        final statut = '${m['statut']}';
        if (statut == 'accepte' || statut == 'doublon') {
          await db.marquer('${m['uuid']}', 1, null);
          statut == 'accepte' ? res.acceptes++ : res.doublons++;
        } else {
          await db.marquer('${m['uuid']}', 2, '${m['motif'] ?? ''}');
          res.rejetes++;
          res.motifs.add('${m['numero']} : ${m['motif']}');
        }
        traites++;
      }
      if (traites == 0) break;
    }
    if (chargement?.idChargement == idChargement) {
      await rechargerVentes();
      notifyListeners();
    }
    return res;
  }

  Future<Map<String, dynamic>?> arreter(int idChargement) async {
    final restant = await db.nbAEnvoyer(idChargement);
    final r = await enLigne(() => api.arret(idChargement, restant));
    final arret = r['arret'] == null ? null : Map<String, dynamic>.from(r['arret'] as Map);
    await db.cloreChargement(idChargement, arret == null ? null : (arret['id_arret'] as num).toInt());
    if (chargement?.idChargement == idChargement) {
      chargement = null;
      ventes = [];
      phase = Phase.accueil;
    }
    notifyListeners();
    return arret;
  }

  Future<void> imprimerBon(Map<String, dynamic> arret) =>
      printer.bonArret(arret: arret, convoyeur: nom, codeTerminal: codeTerminal);
}
