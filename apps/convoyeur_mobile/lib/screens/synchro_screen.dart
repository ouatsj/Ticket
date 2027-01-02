import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';

/// Passage en ligne : envoi des ventes, récapitulatif serveur, arrêt de compte et bon d'arrêt.
class SynchroScreen extends StatefulWidget {
  const SynchroScreen({super.key, required this.idChargement});

  final int idChargement;

  @override
  State<SynchroScreen> createState() => _SynchroScreenState();
}

class _SynchroScreenState extends State<SynchroScreen> {
  bool _occupe = false;
  String? _erreur;
  ResultatSynchro? _synchro;
  Map<String, dynamic>? _recap;
  int _restant = 0;
  Map<String, dynamic>? _arret;
  bool _arretSansTicket = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _envoyer());
  }

  Future<bool> _gererErreur(Object e) async {
    if (e is ApiException && (e.status == 401 || e.code == 'mdp_a_changer')) {
      if (mounted) Navigator.of(context).pop();
      return true;
    }
    if (mounted) setState(() => _erreur = e is ApiException ? e.message : '$e');
    return false;
  }

  Future<void> _envoyer() async {
    final s = context.read<AppState>();
    setState(() {
      _occupe = true;
      _erreur = null;
    });
    try {
      final r = await s.synchroniser(widget.idChargement);
      final recap = await s.enLigne(() => s.api.recapArret(widget.idChargement));
      final restant = await s.db.nbAEnvoyer(widget.idChargement);
      if (!mounted) return;
      setState(() {
        _synchro = r;
        _recap = recap;
        _restant = restant;
      });
    } catch (e) {
      await _gererErreur(e);
    } finally {
      if (mounted) setState(() => _occupe = false);
    }
  }

  Future<void> _arreter() async {
    final s = context.read<AppState>();
    final ok = await showDialog<bool>(
      context: context,
      builder: (ctx) => AlertDialog(
        title: const Text('Faire l\'arrêt de compte ?'),
        content: Text('${_recap?['nb_tickets']} ticket(s) pour ${fcfa((_recap?['total'] as num?) ?? 0)}.\n\n'
            'Vous ne pourrez plus vendre sur ce départ. Remettez ensuite l\'argent et le bon au chef guichet.'),
        actions: [
          TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Annuler')),
          FilledButton(
            style: FilledButton.styleFrom(minimumSize: const Size(120, 44)),
            onPressed: () => Navigator.pop(ctx, true),
            child: const Text('Confirmer'),
          ),
        ],
      ),
    );
    if (ok != true || !mounted) return;
    setState(() {
      _occupe = true;
      _erreur = null;
    });
    try {
      final a = await s.arreter(widget.idChargement);
      if (!mounted) return;
      setState(() {
        _arret = a;
        _arretSansTicket = a == null;
      });
      if (a != null) await _imprimerBon();
    } catch (e) {
      await _gererErreur(e);
    } finally {
      if (mounted) setState(() => _occupe = false);
    }
  }

  Future<void> _imprimerBon() async {
    final a = _arret;
    if (a == null) return;
    try {
      await context.read<AppState>().imprimerBon(a);
    } catch (e) {
      if (mounted) afficherMessage(context, 'Bon non imprimé : $e', erreur: true);
    }
  }

  Widget _carte(String titre, List<Widget> enfants, {Color? couleur}) => Card(
        color: couleur,
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(titre, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const SizedBox(height: 8),
            ...enfants,
          ]),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final termine = _arret != null || _arretSansTicket;
    final sync = _synchro;
    final recap = _recap;
    final lignes = ((recap?['lignes'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();

    return PopScope(
      canPop: !_occupe,
      child: Scaffold(
        appBar: AppBar(
          title: Text(termine ? 'Arrêt de compte' : 'Passer en ligne'),
          automaticallyImplyLeading: !termine,
        ),
        body: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (_occupe) const LinearProgressIndicator(),
            if (_erreur != null)
              _carte('Problème', [
                Text(_erreur!, style: const TextStyle(color: Couleurs.rouge, fontSize: 16)),
                const SizedBox(height: 12),
                if (!termine) FilledButton(onPressed: _occupe ? null : _envoyer, child: const Text('Réessayer')),
              ], couleur: const Color(0xFFFDECEC)),
            if (sync != null && !termine)
              _carte('Envoi des ventes', [
                Text('Acceptées : ${sync.acceptes}', style: const TextStyle(fontSize: 16)),
                Text('Déjà reçues : ${sync.doublons}', style: const TextStyle(fontSize: 16)),
                Text('Refusées : ${sync.rejetes}',
                    style: TextStyle(fontSize: 16, color: sync.rejetes > 0 ? Couleurs.rouge : null)),
                for (final m in sync.motifs) Text(m, style: const TextStyle(color: Couleurs.rouge)),
                if (_restant > 0) Text('$_restant vente(s) encore à envoyer.', style: const TextStyle(color: Couleurs.orange)),
              ]),
            if (recap != null && !termine)
              _carte('Récapitulatif reçu par le serveur', [
                for (final l in lignes)
                  Padding(
                    padding: const EdgeInsets.symmetric(vertical: 2),
                    child: Row(children: [
                      Expanded(child: Text('${l['destination']}  ×${l['nb']}')),
                      Text(fcfa(l['total'] as num)),
                    ]),
                  ),
                const Divider(),
                Row(children: [
                  Expanded(child: Text('${recap['nb_tickets']} ticket(s)', style: const TextStyle(fontWeight: FontWeight.w700))),
                  Text(fcfa(recap['total'] as num), style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800)),
                ]),
                const SizedBox(height: 16),
                FilledButton.icon(
                  onPressed: _occupe || _restant > 0 ? null : _arreter,
                  icon: const Icon(Icons.receipt_long),
                  label: const Text('Faire l\'arrêt de compte'),
                ),
                const SizedBox(height: 8),
                OutlinedButton(
                  style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                  onPressed: _occupe ? null : () => Navigator.of(context).pop(),
                  child: const Text('Retour'),
                ),
              ]),
            if (_arret != null)
              _carte('Arrêt n°${_arret!['id_arret']} enregistré', [
                Text('${_arret!['nb_tickets']} ticket(s)', style: const TextStyle(fontSize: 16)),
                Text(fcfa(_arret!['montant_du'] as num), style: const TextStyle(fontSize: 30, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
                const SizedBox(height: 8),
                const Text('En attente de validation : remettez l\'argent et le bon au chef guichet.'),
                const SizedBox(height: 16),
                OutlinedButton.icon(
                  style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(48)),
                  onPressed: _imprimerBon,
                  icon: const Icon(Icons.print),
                  label: const Text('Réimprimer le bon'),
                ),
              ], couleur: const Color(0xFFE8F5EC)),
            if (_arretSansTicket)
              _carte('Départ clôturé', [const Text('Aucun ticket à arrêter sur ce départ.')]),
            if (termine) ...[
              const SizedBox(height: 8),
              FilledButton(
                onPressed: () => Navigator.of(context).popUntil((r) => r.isFirst),
                child: const Text('Terminer'),
              ),
            ],
          ],
        ),
      ),
    );
  }
}
