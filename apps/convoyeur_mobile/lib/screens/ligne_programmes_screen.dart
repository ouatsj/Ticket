import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';

/// Programmes du jour d'une ligne affectée. Le chargement passe le terminal hors ligne.
class LigneProgrammesScreen extends StatefulWidget {
  const LigneProgrammesScreen({
    super.key,
    required this.ligne,
    required this.departs,
    required this.bloque,
    required this.motif,
  });

  final Map<String, dynamic> ligne;
  final List<Map<String, dynamic>> departs;
  final bool bloque;
  final String motif;

  @override
  State<LigneProgrammesScreen> createState() => _LigneProgrammesScreenState();
}

class _LigneProgrammesScreenState extends State<LigneProgrammesScreen> {
  String? _envoiDepart;

  Future<void> _charger(Map<String, dynamic> d) async {
    if (widget.bloque) {
      afficherMessage(context, widget.motif, erreur: true);
      return;
    }
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Charger ce départ ?'),
        content: Text('${d['heure']} — ${d['ligne']}\n\nLe terminal passera hors ligne jusqu\'à votre arrivée.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Annuler')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(120, 44)),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Charger'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() => _envoiDepart = '${d['code_progr']}');
    try {
      await context.read<AppState>().chargerDepart('${d['code_progr']}');
      if (!mounted) return;
      // L'écran est poussé au-dessus de l'accueil : sans ce retour, la vente reste masquée.
      Navigator.of(context).popUntil((route) => route.isFirst);
    } on ApiException catch (e) {
      if (mounted) afficherMessage(context, e.message, erreur: true);
    } finally {
      if (mounted) setState(() => _envoiDepart = null);
    }
  }

  @override
  Widget build(BuildContext context) {
    final nom = '${widget.ligne['nom_ligne'] ?? ''}';
    final departs = widget.departs.where((d) => !heureDepartPassee('${d['heure'] ?? ''}')).toList();
    return Scaffold(
      appBar: AppBar(title: Text(nom)),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(
            '${widget.ligne['gare_depart']} → ${widget.ligne['gare_arrivee']}',
            style: const TextStyle(fontSize: 16, color: Couleurs.gris),
          ),
          const SizedBox(height: 12),
          if (widget.bloque)
            Card(
              color: const Color(0xFFFDECEC),
              child: Padding(
                padding: const EdgeInsets.all(16),
                child: Text(widget.motif, style: const TextStyle(fontSize: 16, color: Couleurs.rouge)),
              ),
            ),
          if (departs.isEmpty)
            const Padding(
              padding: EdgeInsets.all(16),
              child: Text('Aucun départ restant aujourd\'hui sur cette ligne.', style: TextStyle(color: Couleurs.gris)),
            ),
          for (final d in departs)
            Card(
              child: ListTile(
                enabled: !widget.bloque && _envoiDepart == null,
                leading: Text('${d['heure']}', style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
                title: Text('${d['ligne']}', style: const TextStyle(fontWeight: FontWeight.w600)),
                subtitle: Text('${d['gare_depart']} → ${d['gare_arrivee']} · ${d['code_progr']}'),
                trailing: _envoiDepart == d['code_progr']
                    ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(strokeWidth: 3))
                    : const Icon(Icons.download),
                onTap: () => _charger(d),
              ),
            ),
        ],
      ),
    );
  }
}
