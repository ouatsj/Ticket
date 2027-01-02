import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';
import '../widgets/types_bagage.dart';

class FactureTicketScreen extends StatefulWidget {
  const FactureTicketScreen({super.key, this.nonFacture = false});

  final bool nonFacture;

  @override
  State<FactureTicketScreen> createState() => _FactureTicketScreenState();
}

class _FactureTicketScreenState extends State<FactureTicketScreen> {
  final _code = TextEditingController();
  final _contenu = TextEditingController();
  final _nombre = TextEditingController(text: '1');
  final _valeur = TextEditingController();
  final _prix = TextEditingController();
  final _choisis = <String>{};
  List<String> _types = TypesBagage.libelles.keys.toList();
  Map<String, dynamic>? _ticket;
  bool _envoi = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _chargerTypes();
  }

  Future<void> _chargerTypes() async {
    try {
      final r = await context.read<AppState>().enLigne(() => context.read<AppState>().api.catalogue());
      final t = ((r['types'] as List?) ?? const []).map((e) => '$e').toList();
      if (t.isNotEmpty && mounted) setState(() => _types = t);
    } catch (_) {}
  }

  @override
  void dispose() {
    _code.dispose();
    _contenu.dispose();
    _nombre.dispose();
    _valeur.dispose();
    _prix.dispose();
    super.dispose();
  }

  Future<void> _verifier() async {
    if (_code.text.trim().isEmpty) {
      setState(() => _erreur = 'Saisissez le code du ticket.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      final r = await context.read<AppState>().enLigne(() => context.read<AppState>().api.ticket(_code.text.trim()));
      if (!mounted) return;
      setState(() => _ticket = Map<String, dynamic>.from(r['ticket'] as Map));
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  Future<void> _enregistrer() async {
    if (_ticket == null) {
      setState(() => _erreur = 'Vérifiez d\'abord le ticket.');
      return;
    }
    if (_choisis.isEmpty || _contenu.text.trim().isEmpty) {
      setState(() => _erreur = 'Indiquez le type et le contenu.');
      return;
    }
    if (!widget.nonFacture && _prix.text.trim().isEmpty) {
      setState(() => _erreur = 'Indiquez les frais.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    final body = {
      'code_ticket': _code.text.trim(),
      'types': _choisis.toList(),
      'contenu': _contenu.text.trim(),
      'nombre': _nombre.text.trim(),
      'valeur': _valeur.text.trim(),
      if (!widget.nonFacture) 'prix': _prix.text.trim(),
    };
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => widget.nonFacture ? s.api.facturerNonFacture(body) : s.api.facturerTicket(body));
      final recu = Map<String, dynamic>.from(r['recu'] as Map);
      final impression = await s.imprimerRecu(recu);
      if (!mounted) return;
      await s.rafraichirAccueil();
      if (!mounted) return;
      afficherMessage(
        context,
        impression ?? 'Bagage ${recu['recu']} enregistré et imprimé.',
        erreur: impression != null,
      );
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final t = _ticket;
    return Scaffold(
      appBar: AppBar(title: Text(widget.nonFacture ? 'Ticket non facturé' : 'Bagages avec ticket')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          TextField(
            controller: _code,
            style: const TextStyle(fontSize: 20),
            decoration: const InputDecoration(labelText: 'Code ticket'),
            textInputAction: TextInputAction.search,
            onSubmitted: (_) => _verifier(),
          ),
          const SizedBox(height: 12),
          FilledButton(onPressed: _envoi ? null : _verifier, child: const Text('Vérifier le ticket')),
          if (t != null) ...[
            const SizedBox(height: 16),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(12),
                child: Text(
                  '${t['nom_client']} ${t['prenom_client']}\n'
                  'Siège ${t['siege']}  ${t['destination']}  ${t['quartier']}\n'
                  'Contact ${t['contact_client']}',
                  style: const TextStyle(fontSize: 16),
                ),
              ),
            ),
          ],
          const SizedBox(height: 16),
          const Text('Type de bagage', style: TextStyle(fontWeight: FontWeight.w700)),
          TypesBagage(
            types: _types,
            choisis: _choisis,
            onChanged: () {
              setState(() {
                if (_contenu.text.trim().isEmpty || TypesBagage.libelles.keys.any((k) => _contenu.text.contains(k))) {
                  _contenu.text = _choisis.join(', ');
                }
              });
            },
          ),
          const SizedBox(height: 12),
          TextField(controller: _contenu, maxLines: 2, decoration: const InputDecoration(labelText: 'Contenu')),
          const SizedBox(height: 12),
          TextField(
            controller: _nombre,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Nombre'),
          ),
          const SizedBox(height: 12),
          TextField(
            controller: _valeur,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Valeur'),
          ),
          if (!widget.nonFacture) ...[
            const SizedBox(height: 12),
            TextField(
              controller: _prix,
              keyboardType: TextInputType.number,
              inputFormatters: [FilteringTextInputFormatter.digitsOnly],
              decoration: const InputDecoration(labelText: 'Frais'),
            ),
          ],
          if (_erreur != null) ...[
            const SizedBox(height: 12),
            Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
          ],
          const SizedBox(height: 20),
          FilledButton(
            onPressed: _envoi ? null : _enregistrer,
            child: _envoi
                ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                : const Text('Enregistrer et imprimer'),
          ),
        ],
      ),
    );
  }
}
