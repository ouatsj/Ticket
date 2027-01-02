import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import '../widgets/choisir_imprimante.dart';
import '../widgets/logo_rakieta.dart';
import 'ligne_programmes_screen.dart';
import 'synchro_screen.dart';

class AccueilScreen extends StatefulWidget {
  const AccueilScreen({super.key});

  @override
  State<AccueilScreen> createState() => _AccueilScreenState();
}

class _AccueilScreenState extends State<AccueilScreen> {
  Map<String, dynamic>? _statut;
  List<Map<String, dynamic>> _departs = [];
  List<Map<String, dynamic>> _lignes = [];
  String? _erreur;
  bool _chargement = true;

  @override
  void initState() {
    super.initState();
    _actualiser();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<AppState>().printer.preparer();
      context.read<UpdateService>().verifier(context, forcer: true);
    });
  }

  Future<void> _actualiser() async {
    final s = context.read<AppState>();
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      final st = await s.enLigne(() => s.api.statut());
      final dp = await s.enLigne(() => s.api.departs());
      await s.rafraichirJeton();
      if (!mounted) return;
      final departs = ((dp['departs'] as List?) ?? const [])
          .map((e) => Map<String, dynamic>.from(e as Map))
          .where((d) => !heureDepartPassee('${d['heure'] ?? ''}'))
          .toList();
      var lignes = ((dp['lignes'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      if (lignes.isEmpty && departs.isNotEmpty) {
        final vus = <String, Map<String, dynamic>>{};
        for (final d in departs) {
          final id = '${d['ident_ligne'] ?? d['ligne']}';
          vus.putIfAbsent(id, () => {
                'ident_ligne': id,
                'nom_ligne': d['ligne'],
                'gare_depart': d['gare_depart'],
                'gare_arrivee': d['gare_arrivee'],
                'nb_programmes': 0,
              });
          vus[id]!['nb_programmes'] = (vus[id]!['nb_programmes'] as int) + 1;
        }
        lignes = vus.values.toList();
      } else {
        for (final lg in lignes) {
          final id = '${lg['ident_ligne'] ?? ''}';
          lg['nb_programmes'] = departs.where((d) {
            if (id.isNotEmpty && d['ident_ligne'] != null) return '${d['ident_ligne']}' == id;
            return '${d['ligne']}' == '${lg['nom_ligne']}';
          }).length;
        }
      }
      setState(() {
        _statut = st;
        _departs = departs;
        _lignes = lignes;
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _ouvrirLigne(Map<String, dynamic> ligne) async {
    final id = '${ligne['ident_ligne'] ?? ''}';
    final departs = _departs.where((d) {
      if (heureDepartPassee('${d['heure'] ?? ''}')) return false;
      if (id.isNotEmpty && d['ident_ligne'] != null) {
        return '${d['ident_ligne']}' == id;
      }
      return '${d['ligne']}' == '${ligne['nom_ligne']}';
    }).toList();
    final bloque = _statut?['bloque'] == true;
    await Navigator.of(context).push(MaterialPageRoute(
      builder: (_) => LigneProgrammesScreen(
        ligne: ligne,
        departs: departs,
        bloque: bloque,
        motif: '${_statut?['motif'] ?? ''}',
      ),
    ));
    if (mounted) _actualiser();
  }

  Future<void> _refaireArret(int idChargement) async {
    await Navigator.of(context).push(MaterialPageRoute(builder: (_) => SynchroScreen(idChargement: idChargement)));
    if (mounted) _actualiser();
  }

  Future<void> _menu(String choix) async {
    final s = context.read<AppState>();
    if (choix == 'imprimante') {
      await testerEtChoisirImprimante(context, s.printer, s.codeTerminal);
    } else if (choix == 'choisir_imprimante') {
      final ok = await choisirImprimante(context, s.printer);
      if (ok && mounted) {
        await testerEtChoisirImprimante(context, s.printer, s.codeTerminal);
      }
    } else if (choix == 'maj') {
      await context.read<UpdateService>().verifier(context, signalerAJour: true, forcer: true);
    } else if (choix == 'deconnexion') {
      try {
        await s.deconnecter();
      } on VenteRefusee catch (e) {
        if (mounted) afficherMessage(context, e.message, erreur: true);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final st = _statut;
    final bloque = st?['bloque'] == true;
    final aArreter = ((st?['a_arreter'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    final arrets = ((st?['arrets'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    final rejets = ((st?['rejets'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

    return PopScope(
      canPop: false,
      child: Scaffold(
        appBar: AppBar(
          title: Row(children: [
            const LogoRakieta(hauteur: 32),
            const SizedBox(width: 10),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(s.nom, style: const TextStyle(fontSize: 18)),
                Text('Terminal ${s.codeTerminal} · en ligne', style: const TextStyle(fontSize: 13, color: Colors.white70)),
              ]),
            ),
          ]),
          actions: [
            IconButton(onPressed: _chargement ? null : _actualiser, icon: const Icon(Icons.refresh)),
            PopupMenuButton<String>(
              onSelected: _menu,
              itemBuilder: (_) => const [
                PopupMenuItem(value: 'imprimante', child: Text('Tester l\'imprimante')),
                PopupMenuItem(value: 'choisir_imprimante', child: Text('Choisir l\'imprimante')),
                PopupMenuItem(value: 'maj', child: Text('Vérifier les mises à jour')),
                PopupMenuItem(value: 'deconnexion', child: Text('Se déconnecter')),
              ],
            ),
          ],
        ),
        body: RefreshIndicator(
          onRefresh: _actualiser,
          child: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              if (_chargement && st == null) const Padding(padding: EdgeInsets.all(40), child: Center(child: CircularProgressIndicator())),
              if (_erreur != null)
                Card(
                  color: const Color(0xFFFDECEC),
                  child: ListTile(
                    leading: const Icon(Icons.wifi_off, color: Couleurs.rouge),
                    title: Text(_erreur!),
                    trailing: TextButton(onPressed: _actualiser, child: const Text('Réessayer')),
                  ),
                ),
              if (bloque)
                Card(
                  color: const Color(0xFFFDECEC),
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Row(children: [
                      const Icon(Icons.block, color: Couleurs.rouge, size: 32),
                      const SizedBox(width: 12),
                      Expanded(child: Text('${st!['motif']}', style: const TextStyle(fontSize: 16, color: Couleurs.rouge))),
                    ]),
                  ),
                ),
              for (final r in rejets)
                Card(
                  color: const Color(0xFFFFF4E0),
                  child: ListTile(
                    leading: const Icon(Icons.reply, color: Couleurs.orange),
                    title: Text('Arrêt du départ ${r['code_progr']} rejeté'),
                    subtitle: Text('Motif : ${r['motif']}'),
                  ),
                ),
              for (final c in aArreter)
                Card(
                  child: ListTile(
                    leading: const Icon(Icons.receipt_long, color: Couleurs.orange),
                    title: Text('Départ ${c['code_progr']} : ${c['nb_tickets']} ticket(s), ${fcfa(c['total'] as num)}'),
                    subtitle: const Text('Tickets non arrêtés'),
                    trailing: FilledButton(
                      style: FilledButton.styleFrom(minimumSize: const Size(100, 40)),
                      onPressed: () => _refaireArret((c['id_chargement'] as num).toInt()),
                      child: const Text('Arrêt'),
                    ),
                  ),
                ),
              for (final a in arrets)
                Card(
                  child: ListTile(
                    leading: Icon(a['statut'] == 'manquant' ? Icons.warning_amber : Icons.hourglass_top,
                        color: a['statut'] == 'manquant' ? Couleurs.rouge : Couleurs.gris),
                    title: Text('Arrêt n°${a['id_arret']} — ${a['statut_libelle']}'),
                    subtitle: Text(a['statut'] == 'manquant'
                        ? 'Remis ${fcfa(a['montant_remis'] as num)} sur ${fcfa(a['montant_du'] as num)} — reste ${fcfa(a['reste_du'] as num)}'
                        : 'Montant à remettre : ${fcfa(a['montant_du'] as num)}'),
                  ),
                ),
              const SizedBox(height: 12),
              const Text('Vos lignes', style: TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
              const SizedBox(height: 8),
              if (!_chargement && _lignes.isEmpty && _erreur == null)
                const Padding(
                  padding: EdgeInsets.all(16),
                  child: Text('Aucune ligne affectée à votre compte.', style: TextStyle(color: Couleurs.gris)),
                ),
              for (final lg in _lignes)
                Card(
                  child: InkWell(
                    onTap: () => _ouvrirLigne(lg),
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Row(children: [
                        Expanded(
                          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                            Text('${lg['nom_ligne']}', style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
                            const SizedBox(height: 4),
                            Text('${lg['gare_depart']} → ${lg['gare_arrivee']}', style: const TextStyle(color: Couleurs.gris)),
                          ]),
                        ),
                        Column(children: [
                          Text('${lg['nb_programmes'] ?? 0}',
                              style: TextStyle(
                                fontSize: 28,
                                fontWeight: FontWeight.w800,
                                color: bloque ? Couleurs.gris : Couleurs.bleu,
                              )),
                          const Text('départs', style: TextStyle(fontSize: 12, color: Couleurs.gris)),
                        ]),
                      ]),
                    ),
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }
}
