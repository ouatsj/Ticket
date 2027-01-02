import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/bordereau_pdf.dart';
import '../theme.dart';

class BordereauxScreen extends StatefulWidget {
  const BordereauxScreen({super.key});

  @override
  State<BordereauxScreen> createState() => _BordereauxScreenState();
}

class _BordereauxScreenState extends State<BordereauxScreen> {
  List<Map<String, dynamic>> _items = [];
  bool _chargement = true;
  String? _erreur;
  DateTime? _debut;
  DateTime? _fin;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  String _iso(DateTime d) =>
      '${d.year.toString().padLeft(4, '0')}-${d.month.toString().padLeft(2, '0')}-${d.day.toString().padLeft(2, '0')}';

  Future<void> _charger() async {
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.bordereaux(
            debut: _debut == null ? '' : _iso(_debut!),
            fin: _fin == null ? '' : _iso(_fin!),
          ));
      if (!mounted) return;
      setState(() {
        _items = ((r['bordereaux'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _periode() async {
    final debut = await showDatePicker(
      context: context,
      initialDate: _debut ?? DateTime.now(),
      firstDate: DateTime.now().subtract(const Duration(days: 90)),
      lastDate: DateTime.now(),
      helpText: 'Date de début',
    );
    if (debut == null || !mounted) return;
    final fin = await showDatePicker(
      context: context,
      initialDate: _fin ?? debut,
      firstDate: debut,
      lastDate: DateTime.now(),
      helpText: 'Date de fin',
    );
    if (fin == null) return;
    setState(() {
      _debut = debut;
      _fin = fin;
    });
    await _charger();
  }

  Future<void> _reimprimer(Map<String, dynamic> item) async {
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.bordereau('${item['id']}'));
      final bordereau = Map<String, dynamic>.from(r['bordereau'] as Map);
      await imprimerBordereau(bordereau);
      if (mounted) afficherMessage(context, 'Bordereau ${item['id']} envoyé à l\'impression.');
    } on ApiException catch (e) {
      if (mounted) afficherMessage(context, e.message, erreur: true);
    } catch (e) {
      if (mounted) afficherMessage(context, 'Impression impossible : $e', erreur: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final titre = (_debut != null && _fin != null) ? 'Bordereaux ${_iso(_debut!)} → ${_iso(_fin!)}' : 'Bordereaux du jour';
    return Scaffold(
      appBar: AppBar(
        title: Text(titre),
        actions: [
          IconButton(tooltip: 'Période', onPressed: _periode, icon: const Icon(Icons.date_range)),
          if (_debut != null)
            IconButton(
              tooltip: 'Aujourd\'hui',
              onPressed: () {
                setState(() {
                  _debut = null;
                  _fin = null;
                });
                _charger();
              },
              icon: const Icon(Icons.today),
            ),
        ],
      ),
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
                      child: Text('Aucun bordereau sur cette période.', textAlign: TextAlign.center),
                    ),
                  for (final it in _items)
                    Card(
                      child: ListTile(
                        title: Text('N° ${it['id']}  ${it['ligne']}'),
                        subtitle: Text('${it['quartier']}\n${it['depart']}\n${it['chauffeur']}  ${it['convoyeur']}'),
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
