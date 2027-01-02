import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';
import '../widgets/types_bagage.dart';

class FactureLigneScreen extends StatefulWidget {
  const FactureLigneScreen({super.key, required this.envoi});

  final bool envoi;

  @override
  State<FactureLigneScreen> createState() => _FactureLigneScreenState();
}

class _FactureLigneScreenState extends State<FactureLigneScreen> {
  final _contenu = TextEditingController();
  final _nombre = TextEditingController(text: '1');
  final _valeur = TextEditingController();
  final _prix = TextEditingController();
  final _contactExp = TextEditingController();
  final _contact = TextEditingController();
  final _nom = TextEditingController();
  final _prenom = TextEditingController();
  final _cnib = TextEditingController();
  final _choisis = <String>{};
  List<String> _types = TypesBagage.libelles.keys.toList();
  List<Map<String, dynamic>> _lignes = [];
  List<String> _quartiers = [];
  String? _ligne;
  String? _quartier;
  bool _envoiReseau = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.catalogue());
      if (!mounted) return;
      setState(() {
        _types = ((r['types'] as List?) ?? const []).map((e) => '$e').toList();
        _lignes = ((r['lignes'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  Future<void> _choisirLigne(String? ident) async {
    setState(() {
      _ligne = ident;
      _quartier = null;
      _quartiers = [];
    });
    if (ident == null || ident.isEmpty) return;
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.quartiers(ident));
      if (!mounted) return;
      setState(() {
        _quartiers = ((r['quartiers'] as List?) ?? const [])
            .map((e) => '${(e as Map)['nom_quartier']}')
            .where((e) => e.isNotEmpty)
            .toList();
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  Future<void> _chercherClient() async {
    final c = _contact.text.trim();
    if (c.length < 6) return;
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.client(c));
      final cli = r['client'];
      if (cli is Map && mounted) {
        setState(() {
          _nom.text = '${cli['nom_client'] ?? ''}';
          _prenom.text = '${cli['prenom_client'] ?? ''}';
          if (!widget.envoi) _cnib.text = '${cli['num_CNIB'] ?? ''}';
        });
      }
    } catch (_) {}
  }

  @override
  void dispose() {
    _contenu.dispose();
    _nombre.dispose();
    _valeur.dispose();
    _prix.dispose();
    _contactExp.dispose();
    _contact.dispose();
    _nom.dispose();
    _prenom.dispose();
    _cnib.dispose();
    super.dispose();
  }

  Future<void> _enregistrer() async {
    if (_ligne == null || _choisis.isEmpty || _contenu.text.trim().isEmpty || _prix.text.trim().isEmpty) {
      setState(() => _erreur = 'Ligne, type, contenu et frais sont obligatoires.');
      return;
    }
    if (_contact.text.trim().isEmpty || _nom.text.trim().isEmpty || _prenom.text.trim().isEmpty) {
      setState(() => _erreur = widget.envoi ? 'Destinataire incomplet.' : 'Client incomplet.');
      return;
    }
    if (widget.envoi && _contactExp.text.trim().isEmpty) {
      setState(() => _erreur = 'Contact expéditeur obligatoire.');
      return;
    }
    setState(() {
      _envoiReseau = true;
      _erreur = null;
    });
    final body = <String, dynamic>{
      'ident_ligne': _ligne,
      'quartier': _quartier ?? '',
      'types': _choisis.toList(),
      'contenu': _contenu.text.trim(),
      'nombre': _nombre.text.trim(),
      'valeur': _valeur.text.trim(),
      'prix': _prix.text.trim(),
      'contact': _contact.text.trim(),
      'nom': _nom.text.trim(),
      'prenom': _prenom.text.trim(),
      if (widget.envoi) 'contact_expediteur': _contactExp.text.trim(),
      if (!widget.envoi) 'cnib': _cnib.text.trim(),
    };
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => widget.envoi ? s.api.facturerEnvoi(body) : s.api.facturerAutre(body));
      final recu = Map<String, dynamic>.from(r['recu'] as Map);
      final impression = await s.imprimerRecu(recu);
      if (!mounted) return;
      await s.rafraichirAccueil();
      if (!mounted) return;
      afficherMessage(context, impression ?? 'Bagage ${recu['recu']} enregistré et imprimé.', erreur: impression != null);
      Navigator.of(context).pop();
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoiReseau = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(widget.envoi ? 'Bagages envoi' : 'Autres facturations')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          DropdownButtonFormField<String>(
            value: _ligne,
            decoration: const InputDecoration(labelText: 'Ligne'),
            items: [
              for (final l in _lignes)
                DropdownMenuItem(value: '${l['ident_ligne']}', child: Text('${l['nom_ligne']}')),
            ],
            onChanged: _choisirLigne,
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _quartier,
            decoration: const InputDecoration(labelText: 'Quartier destination'),
            items: [
              for (final q in _quartiers) DropdownMenuItem(value: q, child: Text(q)),
            ],
            onChanged: (v) => setState(() => _quartier = v),
          ),
          const SizedBox(height: 16),
          const Text('Type de bagage', style: TextStyle(fontWeight: FontWeight.w700)),
          TypesBagage(
            types: _types,
            choisis: _choisis,
            onChanged: () {
              setState(() {
                if (_contenu.text.trim().isEmpty) _contenu.text = _choisis.join(', ');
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
          const SizedBox(height: 12),
          TextField(
            controller: _prix,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Frais'),
          ),
          if (widget.envoi) ...[
            const SizedBox(height: 12),
            TextField(
              controller: _contactExp,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Contact expéditeur'),
            ),
          ],
          const SizedBox(height: 12),
          TextField(
            controller: _contact,
            keyboardType: TextInputType.phone,
            decoration: InputDecoration(labelText: widget.envoi ? 'Contact destinataire' : 'Contact client'),
            onEditingComplete: _chercherClient,
          ),
          const SizedBox(height: 12),
          TextField(controller: _nom, decoration: const InputDecoration(labelText: 'Nom')),
          const SizedBox(height: 12),
          TextField(controller: _prenom, decoration: const InputDecoration(labelText: 'Prénom')),
          if (!widget.envoi) ...[
            const SizedBox(height: 12),
            TextField(controller: _cnib, decoration: const InputDecoration(labelText: 'N° CNIB')),
          ],
          if (_erreur != null) ...[
            const SizedBox(height: 12),
            Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
          ],
          const SizedBox(height: 20),
          FilledButton(
            onPressed: _envoiReseau ? null : _enregistrer,
            child: _envoiReseau
                ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                : const Text('Enregistrer et imprimer'),
          ),
        ],
      ),
    );
  }
}
