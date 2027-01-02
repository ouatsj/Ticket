import 'dart:convert';

import 'package:intl/intl.dart';

final _fcfa = NumberFormat.decimalPattern('fr_FR');

String fcfa(num n) => '${_fcfa.format(n.round())} F';

/// Vrai si l'heure de départ (H:i) est déjà passée. La minute en cours reste proposée.
bool heureDepartPassee(String heure, [DateTime? maintenant]) {
  final m = RegExp(r'^(\d{1,2}):(\d{2})').firstMatch(heure.trim());
  if (m == null) return false;
  final now = maintenant ?? DateTime.now();
  final h = int.parse(m.group(1)!);
  final min = int.parse(m.group(2)!);
  return h < now.hour || (h == now.hour && min < now.minute);
}

class Destination {
  Destination({required this.valeur, required this.type, required this.libelle, required this.prix, required this.ordre});

  factory Destination.fromJson(Map<String, dynamic> j) => Destination(
        valeur: '${j['valeur']}',
        type: '${j['type']}',
        libelle: '${j['libelle']}',
        prix: (j['prix'] as num).toDouble(),
        ordre: (j['ordre'] as num?)?.toInt() ?? 0,
      );

  final String valeur;
  final String type;
  final String libelle;
  final double prix;
  final int ordre;
}

class Chargement {
  Chargement({required this.idChargement, required this.paquet, required this.chargeLe, required this.statut});

  factory Chargement.fromRow(Map<String, Object?> r) => Chargement(
        idChargement: r['id_chargement'] as int,
        paquet: Map<String, dynamic>.from(jsonDecode(r['paquet'] as String) as Map),
        chargeLe: DateTime.parse(r['charge_le'] as String),
        statut: r['statut'] as String,
      );

  final int idChargement;
  final Map<String, dynamic> paquet;
  final DateTime chargeLe;
  final String statut;

  String get codeProgr => '${paquet['code_progr']}';
  String get ligne => '${paquet['ligne'] ?? ''}';
  String get heure => '${paquet['heure'] ?? ''}';
  String get dateDepart => '${paquet['date_depart'] ?? ''}';
  String get gareDepart => '${paquet['gare_depart_nom'] ?? ''}';
  String get compagnie => '${paquet['compagnie'] ?? ''}';
  String get compagnieContact => '${paquet['compagnie_contact'] ?? ''}';
  int? get placesRestantes => (paquet['places_restantes'] as num?)?.toInt();
  int get plafondTickets => (paquet['plafond_tickets'] as num?)?.toInt() ?? 300;
  int get plafondHeures => (paquet['plafond_heures'] as num?)?.toInt() ?? 24;
  DateTime get expireLe => chargeLe.add(Duration(hours: plafondHeures));

  List<Destination> get destinations {
    final l = ((paquet['destinations'] as List?) ?? const [])
        .map((e) => Destination.fromJson(Map<String, dynamic>.from(e as Map)))
        .toList();
    l.sort((a, b) => a.ordre.compareTo(b.ordre));
    return l;
  }
}

class Vente {
  Vente({
    required this.uuid,
    required this.numero,
    required this.idChargement,
    required this.destination,
    required this.libelle,
    required this.type,
    required this.prix,
    required this.venduLe,
    this.reimpressions = 0,
    this.synchro = 0,
    this.motif,
  });

  factory Vente.fromRow(Map<String, Object?> r) => Vente(
        uuid: r['uuid'] as String,
        numero: r['numero'] as String,
        idChargement: r['id_chargement'] as int,
        destination: r['destination'] as String,
        libelle: r['libelle'] as String,
        type: r['type'] as String,
        prix: (r['prix'] as num).toDouble(),
        venduLe: DateTime.parse(r['vendu_le'] as String),
        reimpressions: r['reimpressions'] as int,
        synchro: r['synchro'] as int,
        motif: r['motif'] as String?,
      );

  final String uuid;
  final String numero;
  final int idChargement;
  final String destination;
  final String libelle;
  final String type;
  final double prix;
  final DateTime venduLe;
  final int reimpressions;

  /// 0 à envoyer, 1 reçu par le serveur, 2 refusé par le serveur.
  final int synchro;
  final String? motif;

  Map<String, Object?> toRow() => {
        'uuid': uuid,
        'numero': numero,
        'id_chargement': idChargement,
        'destination': destination,
        'libelle': libelle,
        'type': type,
        'prix': prix,
        'vendu_le': venduLe.toIso8601String(),
        'reimpressions': reimpressions,
        'synchro': synchro,
        'motif': motif,
      };

  Map<String, dynamic> toApi() => {
        'uuid': uuid,
        'numero': numero,
        'id_chargement': idChargement,
        'destination': destination,
        'prix': prix,
        'vendu_le': DateFormat('yyyy-MM-dd HH:mm:ss').format(venduLe),
        'reimpressions': reimpressions,
      };
}

class LigneRecap {
  LigneRecap(this.libelle, this.prix, this.nb, this.total);

  final String libelle;
  final double prix;
  final int nb;
  final double total;
}

List<LigneRecap> recapVentes(Iterable<Vente> ventes) {
  final m = <String, LigneRecap>{};
  for (final v in ventes) {
    final k = '${v.libelle}|${v.prix}';
    final o = m[k];
    m[k] = LigneRecap(v.libelle, v.prix, (o?.nb ?? 0) + 1, (o?.total ?? 0) + v.prix);
  }
  return m.values.toList();
}
