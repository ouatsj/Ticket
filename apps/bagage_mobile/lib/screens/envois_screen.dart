import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../format.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';
import 'bordereau_form_screen.dart';
import 'envoi_form_screen.dart';

class EnvoisScreen extends StatefulWidget {
  const EnvoisScreen({super.key});

  @override
  State<EnvoisScreen> createState() => _EnvoisScreenState();
}

class _EnvoisScreenState extends State<EnvoisScreen> {
  List<Map<String, dynamic>> _items = [];
  bool _chargement = true;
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
      final r = await s.enLigne(() => s.api.nonEnvoyes());
      if (!mounted) return;
      setState(() {
        _items = ((r['bagages'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _ouvrirEnvoi([Map<String, dynamic>? bagage]) async {
    final ok = await Navigator.of(context).push<bool>(
      MaterialPageRoute(builder: (_) => EnvoiFormScreen(bagage: bagage)),
    );
    if (ok == true && mounted) _charger();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Bagages non envoyés')),
      body: _chargement
          ? const Center(child: CircularProgressIndicator(color: Couleurs.bleu))
          : RefreshIndicator(
              onRefresh: _charger,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  FilledButton(
                    onPressed: () => _ouvrirEnvoi(),
                    child: const Text('Enregistrer un envoi'),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(
                    onPressed: () => Navigator.of(context).push(
                      MaterialPageRoute(builder: (_) => const BordereauFormScreen()),
                    ),
                    child: const Text('Bordereau d\'envoi'),
                  ),
                  const SizedBox(height: 16),
                  if (_erreur != null) Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
                  if (_items.isEmpty && _erreur == null)
                    const Padding(
                      padding: EdgeInsets.all(24),
                      child: Text('Aucun bagage en attente d\'envoi.', textAlign: TextAlign.center),
                    ),
                  for (final it in _items)
                    Card(
                      child: ListTile(
                        title: Text('Reçu ${it['id_bagage']}'),
                        subtitle: Text(
                          '${it['client']}\n${it['nom_ligne']}  ${it['nombre']} colis  ${it['contenu']}\n${fcfa((it['prix'] as num?) ?? 0)}',
                        ),
                        isThreeLine: true,
                        trailing: const Icon(Icons.chevron_right),
                        onTap: () => _ouvrirEnvoi(it),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
