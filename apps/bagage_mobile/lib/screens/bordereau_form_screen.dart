import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/bordereau_pdf.dart';
import '../theme.dart';

class BordereauFormScreen extends StatefulWidget {
  const BordereauFormScreen({super.key});

  @override
  State<BordereauFormScreen> createState() => _BordereauFormScreenState();
}

class _BordereauFormScreenState extends State<BordereauFormScreen> {
  List<Map<String, dynamic>> _lignes = [];
  List<String> _quartiers = [];
  List<Map<String, dynamic>> _programmes = [];
  List<String> _chauffeurs = [];
  List<String> _convoyeurs = [];
  String? _ligne;
  String? _quartier;
  String? _programme;
  String? _typeChauffeur;
  String? _typeConvoyeur;
  String? _chauffeur;
  String? _convoyeur;
  DateTime _date = DateTime.now();
  bool _envoi = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _charger();
  }

  String get _dateIso =>
      '${_date.year.toString().padLeft(4, '0')}-${_date.month.toString().padLeft(2, '0')}-${_date.day.toString().padLeft(2, '0')}';

  Future<void> _charger() async {
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.catalogue());
      if (!mounted) return;
      setState(() {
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
      _programme = null;
      _programmes = [];
    });
    if (ident == null || ident.isEmpty) return;
    await _rechargerLigne();
  }

  Future<void> _rechargerLigne() async {
    final ident = _ligne;
    if (ident == null || ident.isEmpty) return;
    try {
      final s = context.read<AppState>();
      final q = await s.enLigne(() => s.api.quartiers(ident));
      final p = await s.enLigne(() => s.api.programmes(ident, _dateIso));
      if (!mounted) return;
      setState(() {
        _quartiers = ((q['quartiers'] as List?) ?? const [])
            .map((e) => '${(e as Map)['nom_quartier']}')
            .where((e) => e.isNotEmpty)
            .toList();
        _programmes = ((p['programmes'] as List?) ?? const []).map((e) => Map<String, dynamic>.from(e as Map)).toList();
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  Future<void> _choisirDate() async {
    final d = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime.now().subtract(const Duration(days: 1)),
      lastDate: DateTime.now().add(const Duration(days: 14)),
    );
    if (d == null) return;
    setState(() {
      _date = d;
      _programme = null;
    });
    await _rechargerLigne();
  }

  Future<void> _chargerPersonnes(String? type, {required bool chauffeur}) async {
    setState(() {
      if (chauffeur) {
        _typeChauffeur = type;
        _chauffeur = null;
        _chauffeurs = [];
      } else {
        _typeConvoyeur = type;
        _convoyeur = null;
        _convoyeurs = [];
      }
    });
    if (type == null || type.isEmpty) return;
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.personnel(type));
      if (!mounted) return;
      final noms = ((r['personnes'] as List?) ?? const []).map((e) => '$e').where((e) => e.isNotEmpty).toList();
      setState(() {
        if (chauffeur) {
          _chauffeurs = noms;
        } else {
          _convoyeurs = noms;
        }
      });
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  Future<void> _enregistrer() async {
    if (_ligne == null || _programme == null || _chauffeur == null) {
      setState(() => _erreur = 'Ligne, programme et chauffeur sont obligatoires.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.creerBordereau({
            'ident_ligne': _ligne,
            'quartier': _quartier ?? '',
            'date': _dateIso,
            'code_progr': _programme,
            'chauffeur': _chauffeur,
            'convoyeur': _convoyeur ?? '',
          }));
      final bordereau = Map<String, dynamic>.from(r['bordereau'] as Map);
      try {
        await imprimerBordereau(bordereau);
        if (mounted) afficherMessage(context, 'Bordereau ${bordereau['id']} enregistré.');
      } catch (e) {
        if (mounted) {
          afficherMessage(context, 'Bordereau ${bordereau['id']} enregistré. Impression impossible : $e', erreur: true);
        }
      }
      if (mounted) Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Bordereau d\'envoi')),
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
            value: _quartiers.contains(_quartier) ? _quartier : null,
            decoration: const InputDecoration(labelText: 'Quartier'),
            items: [
              for (final q in _quartiers) DropdownMenuItem(value: q, child: Text(q)),
            ],
            onChanged: (v) => setState(() => _quartier = v),
          ),
          const SizedBox(height: 12),
          ListTile(
            contentPadding: EdgeInsets.zero,
            title: const Text('Date'),
            subtitle: Text(_dateIso),
            trailing: const Icon(Icons.calendar_today),
            onTap: _choisirDate,
          ),
          DropdownButtonFormField<String>(
            value: _programme,
            decoration: const InputDecoration(labelText: 'Code programme'),
            items: [
              for (final p in _programmes)
                DropdownMenuItem(
                  value: '${p['code_progr']}',
                  child: Text('${p['code_progr']} / ${p['heure']}  ${p['date_progr']}'),
                ),
            ],
            onChanged: (v) => setState(() => _programme = v),
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _typeChauffeur,
            decoration: const InputDecoration(labelText: 'Type chauffeur'),
            items: const [
              DropdownMenuItem(value: 'chauffeur', child: Text('Personnel')),
              DropdownMenuItem(value: 'autrepersonnel', child: Text('Autre personnel')),
            ],
            onChanged: (v) => _chargerPersonnes(v, chauffeur: true),
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _chauffeurs.contains(_chauffeur) ? _chauffeur : null,
            decoration: const InputDecoration(labelText: 'Chauffeur'),
            items: [
              for (final n in _chauffeurs) DropdownMenuItem(value: n, child: Text(n)),
            ],
            onChanged: (v) => setState(() => _chauffeur = v),
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _typeConvoyeur,
            decoration: const InputDecoration(labelText: 'Type convoyeur'),
            items: const [
              DropdownMenuItem(value: 'convoyeur', child: Text('Personnel')),
              DropdownMenuItem(value: 'autrepersonnel', child: Text('Autre personnel')),
            ],
            onChanged: (v) => _chargerPersonnes(v, chauffeur: false),
          ),
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _convoyeurs.contains(_convoyeur) ? _convoyeur : null,
            decoration: const InputDecoration(labelText: 'Convoyeur'),
            items: [
              for (final n in _convoyeurs) DropdownMenuItem(value: n, child: Text(n)),
            ],
            onChanged: (v) => setState(() => _convoyeur = v),
          ),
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
