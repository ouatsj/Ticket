import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../format.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';

class ListeJourScreen extends StatefulWidget {
  const ListeJourScreen({super.key});

  @override
  State<ListeJourScreen> createState() => _ListeJourScreenState();
}

class _ListeJourScreenState extends State<ListeJourScreen> {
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
      final r = await s.enLigne(() => s.api.listes());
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

  Future<void> _reimprimer(Map<String, dynamic> item) async {
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.recu('${item['id_bagage']}'));
      final recu = Map<String, dynamic>.from(r['recu'] as Map);
      final impression = await s.imprimerRecu(recu, duplicata: true);
      if (!mounted) return;
      afficherMessage(context, impression ?? 'Reçu ${recu['recu']} réimprimé.', erreur: impression != null);
    } on ApiException catch (e) {
      if (mounted) afficherMessage(context, e.message, erreur: true);
    }
  }

  String _genre(String g) {
    switch (g) {
      case 'suivi':
        return 'Envoi';
      case 'save':
        return 'Non facturé';
      default:
        return 'Facturé';
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Bagages du jour')),
      body: _chargement
          ? const Center(child: CircularProgressIndicator(color: Couleurs.bleu))
          : RefreshIndicator(
              onRefresh: _charger,
              child: ListView(
                padding: const EdgeInsets.all(16),
                children: [
                  if (_erreur != null) Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
                  if (_items.isEmpty && _erreur == null)
                    const Padding(
                      padding: EdgeInsets.all(24),
                      child: Text('Aucun bagage enregistré aujourd\'hui.', textAlign: TextAlign.center),
                    ),
                  for (final it in _items)
                    Card(
                      child: ListTile(
                        title: Text('Reçu ${it['recu']}  ${_genre('${it['genre']}')}'),
                        subtitle: Text('${it['client']}\n${it['nombre']}  ${it['types']}  ${fcfa((it['prix'] as num?) ?? 0)}'),
                        isThreeLine: true,
                        trailing: IconButton(
                          icon: const Icon(Icons.print),
                          tooltip: 'Réimprimer',
                          onPressed: () => _reimprimer(it),
                        ),
                      ),
                    ),
                ],
              ),
            ),
    );
  }
}
