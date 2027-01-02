class SousGare {
  SousGare({required this.idsousgare, required this.nomsousgare});

  factory SousGare.fromJson(Map<String, dynamic> j) => SousGare(
        idsousgare: (j['idsousgare'] as num?)?.toInt() ?? 0,
        nomsousgare: '${j['nomsousgare'] ?? ''}',
      );

  final int idsousgare;
  final String nomsousgare;
}

class GareBagage {
  GareBagage({
    required this.idengare,
    required this.garenom,
    required this.roleattribut,
    required this.sousgares,
  });

  factory GareBagage.fromJson(Map<String, dynamic> j) => GareBagage(
        idengare: '${j['idengare'] ?? ''}',
        garenom: '${j['garenom'] ?? ''}',
        roleattribut: (j['roleattribut'] as num?)?.toInt() ?? 0,
        sousgares: ((j['sousgares'] as List?) ?? const [])
            .map((e) => SousGare.fromJson(Map<String, dynamic>.from(e as Map)))
            .toList(),
      );

  final String idengare;
  final String garenom;
  final int roleattribut;
  final List<SousGare> sousgares;
}

List<GareBagage> garesDepuisJson(dynamic brut) => ((brut as List?) ?? const [])
    .map((e) => GareBagage.fromJson(Map<String, dynamic>.from(e as Map)))
    .toList();

/// Une seule gare et une seule sous-gare : on peut choisir sans écran.
({String idengare, int idsousgare})? gareUnique(List<GareBagage> gares) {
  if (gares.length != 1) return null;
  final sg = gares.first.sousgares.where((s) => s.idsousgare > 0).toList();
  if (sg.length != 1) return null;
  return (idengare: gares.first.idengare, idsousgare: sg.first.idsousgare);
}

class AccueilBagage {
  AccueilBagage({
    required this.nomAgent,
    required this.codeTerminal,
    required this.garenom,
    required this.nomsousgare,
    required this.recette,
    required this.facturationAutorisee,
    required this.motifBlocage,
    required this.alertes,
  });

  factory AccueilBagage.fromJson(Map<String, dynamic> j) {
    final agent = Map<String, dynamic>.from((j['agent'] as Map?) ?? const {});
    final terminal = Map<String, dynamic>.from((j['terminal'] as Map?) ?? const {});
    final gare = Map<String, dynamic>.from((j['gare'] as Map?) ?? const {});
    final arret = Map<String, dynamic>.from((j['arret'] as Map?) ?? const {});
    final warnings = ((arret['warnings'] as List?) ?? const []).map((e) => '$e').where((e) => e.isNotEmpty).toList();
    final facturation = j['facturation_autorisee'] == true;
    return AccueilBagage(
      nomAgent: '${agent['nom'] ?? ''}',
      codeTerminal: '${terminal['code'] ?? ''}',
      garenom: '${gare['garenom'] ?? ''}',
      nomsousgare: '${gare['nomsousgare'] ?? ''}',
      recette: (j['recette_bagage'] as num?)?.toDouble() ?? 0,
      facturationAutorisee: facturation,
      motifBlocage: motifFacturation(j, arret),
      alertes: warnings,
    );
  }

  final String nomAgent;
  final String codeTerminal;
  final String garenom;
  final String nomsousgare;
  final double recette;
  final bool facturationAutorisee;
  final String motifBlocage;
  final List<String> alertes;
}

String motifFacturation(Map<String, dynamic> accueil, Map<String, dynamic> arret) {
  if (accueil['facturation_autorisee'] == true) return '';
  if (accueil['jours_precedents_non_arretes'] == true) {
    return 'Des bagages des jours précédents ne sont pas arrêtés.';
  }
  final reason = '${arret['reason'] ?? ''}'.trim();
  if (reason.isNotEmpty) return reason;
  return 'Facturation bloquée. Faites l\'arrêt de compte.';
}
