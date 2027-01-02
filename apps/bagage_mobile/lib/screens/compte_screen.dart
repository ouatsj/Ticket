import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../format.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';

class CompteScreen extends StatefulWidget {
  const CompteScreen({super.key});

  @override
  State<CompteScreen> createState() => _CompteScreenState();
}

class _CompteScreenState extends State<CompteScreen> {
  Map<String, dynamic>? _compte;
  String? _compagnie;
  bool _chargement = true;
  bool _action = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.compte());
      if (!mounted) return;
      setState(() => _compte = r);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _arreter() async {
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Arrêter le compte'),
        content: const Text('Les bagages ouverts seront clôturés. Le chef de gare validera ensuite la recette.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Annuler')),
          FilledButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Arrêter')),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() {
      _action = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      await s.enLigne(() => s.api.arreterCompte());
      await s.rafraichirAccueil();
      if (!mounted) return;
      afficherMessage(context, 'Compte arrêté.');
      await _charger();
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _action = false);
    }
  }

  Future<void> _imprimer() async {
    final compagnie = _compagnie;
    if (compagnie == null || compagnie.isEmpty) {
      setState(() => _erreur = 'Choisissez la compagnie.');
      return;
    }
    setState(() {
      _action = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.rapportEpson(compagnie));
      try {
        await s.printer.rapportEpson(r);
        if (mounted) afficherMessage(context, 'Rapport imprimé.');
      } catch (e) {
        if (mounted) afficherMessage(context, 'Impression impossible : $e', erreur: true);
      }
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _action = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _compte;
    final groupes = ((c?['compagnies'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    final rapport = ((c?['rapport_compagnies'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
    final peut = c?['peut_arreter'] == true;
    final arret = Map<String, dynamic>.from((c?['arret'] as Map?) ?? const {});
    return Scaffold(
      appBar: AppBar(title: const Text('Compte')),
      body: _chargement
          ? const Center(child: CircularProgressIndicator(color: Couleurs.bleu))
          : RefreshIndicator(
              onRefresh: _charger,
              child: ListView(
                padding: const EdgeInsets.all(20),
                children: [
                  if (_erreur != null) Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
                  if ('${arret['reason'] ?? ''}'.trim().isNotEmpty) ...[
                    Card(
                      color: const Color(0xFFFFF4E0),
                      child: Padding(
                        padding: const EdgeInsets.all(12),
                        child: Text('${arret['reason']}'),
                      ),
                    ),
                    const SizedBox(height: 12),
                  ],
                  Card(
                    child: Padding(
                      padding: const EdgeInsets.all(16),
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          const Text('BAGAGES À ARRÊTER', style: TextStyle(color: Couleurs.gris, fontWeight: FontWeight.w600)),
                          const SizedBox(height: 4),
                          Text(
                            fcfa((c?['montant'] as num?) ?? 0),
                            style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w800, color: Couleurs.bleu),
                          ),
                          Text('${c?['nombre'] ?? 0} bagage(s)'),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 12),
                  for (final g in groupes)
                    Card(
                      child: ListTile(
                        title: Text('${g['nom_compagnie']}'),
                        subtitle: Text('${g['nombre']} bagage(s)'),
                        trailing: Text(fcfa((g['montant'] as num?) ?? 0), style: const TextStyle(fontWeight: FontWeight.w700)),
                      ),
                    ),
                  if (groupes.isEmpty && _erreur == null)
                    const Padding(
                      padding: EdgeInsets.symmetric(vertical: 12),
                      child: Text('Aucun bagage ouvert sur ce compte.'),
                    ),
                  const SizedBox(height: 8),
                  FilledButton(
                    onPressed: (!_action && peut) ? _arreter : null,
                    child: const Text('Arrêter'),
                  ),
                  const SizedBox(height: 24),
                  const Text('Rapport Epson', style: TextStyle(fontWeight: FontWeight.w700, fontSize: 16)),
                  const SizedBox(height: 8),
                  const Text(
                    'Le rapport reprend les bagages déjà arrêtés, en attente de validation.',
                    style: TextStyle(color: Couleurs.gris),
                  ),
                  const SizedBox(height: 12),
                  DropdownButtonFormField<String>(
                    value: rapport.any((e) => '${e['id']}' == _compagnie) ? _compagnie : null,
                    decoration: const InputDecoration(labelText: 'Compagnie'),
                    items: [
                      for (final e in rapport) DropdownMenuItem(value: '${e['id']}', child: Text('${e['nom']}')),
                    ],
                    onChanged: (v) => setState(() => _compagnie = v),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: _action ? null : _imprimer,
                    child: const Text('Imprimer le rapport'),
                  ),
                ],
              ),
            ),
    );
  }
}
