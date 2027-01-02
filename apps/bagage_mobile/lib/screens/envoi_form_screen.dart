import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';

class EnvoiFormScreen extends StatefulWidget {
  const EnvoiFormScreen({super.key, this.bagage});

  final Map<String, dynamic>? bagage;

  @override
  State<EnvoiFormScreen> createState() => _EnvoiFormScreenState();
}

class _EnvoiFormScreenState extends State<EnvoiFormScreen> {
  final _code = TextEditingController();
  final _nombre = TextEditingController();
  List<Map<String, dynamic>> _lignes = [];
  List<String> _quartiers = [];
  List<Map<String, dynamic>> _programmes = [];
  String? _ligne;
  String? _quartier;
  String? _programme;
  DateTime _date = DateTime.now();
  Map<String, dynamic>? _bagage;
  bool _envoi = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    final b = widget.bagage;
    if (b != null) {
      _bagage = b;
      _code.text = '${b['id_bagage'] ?? ''}';
      _ligne = '${b['ident_ligne'] ?? ''}'.isEmpty ? null : '${b['ident_ligne']}';
      _quartier = '${b['quartier'] ?? ''}'.isEmpty ? null : '${b['quartier']}';
      _nombre.text = '${b['reste'] ?? b['nombre'] ?? ''}';
    }
    _charger();
  }

  @override
  void dispose() {
    _code.dispose();
    _nombre.dispose();
    super.dispose();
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
      if (_ligne != null) await _choisirLigne(_ligne, garderQuartier: true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    }
  }

  Future<void> _choisirLigne(String? ident, {bool garderQuartier = false}) async {
    setState(() {
      _ligne = ident;
      if (!garderQuartier) _quartier = null;
      _quartiers = [];
      _programme = null;
      _programmes = [];
    });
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
      if (_code.text.trim().isNotEmpty) await _chercherRecu();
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
    setState(() => _date = d);
    if (_ligne != null) await _choisirLigne(_ligne, garderQuartier: true);
  }

  Future<void> _chercherRecu() async {
    final code = _code.text.trim();
    if (code.isEmpty) return;
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.envoiRecu(code, ligne: _ligne ?? ''));
      if (!mounted) return;
      final bag = Map<String, dynamic>.from(r['bagage'] as Map);
      setState(() {
        _bagage = bag;
        _erreur = null;
        if (_nombre.text.trim().isEmpty) _nombre.text = '${bag['reste'] ?? bag['nombre'] ?? ''}';
        _ligne ??= '${bag['ident_ligne'] ?? ''}'.isEmpty ? null : '${bag['ident_ligne']}';
      });
    } on ApiException catch (e) {
      if (mounted) {
        setState(() {
          _bagage = null;
          _erreur = e.message;
        });
      }
    }
  }

  Future<void> _enregistrer() async {
    if (_ligne == null || _programme == null || _code.text.trim().isEmpty || _nombre.text.trim().isEmpty) {
      setState(() => _erreur = 'Ligne, date, reçu, programme et nombre sont obligatoires.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      final s = context.read<AppState>();
      final r = await s.enLigne(() => s.api.enregistrerEnvoi({
            'code': _code.text.trim(),
            'ident_ligne': _ligne,
            'quartier': _quartier ?? '',
            'code_progr': _programme,
            'nombre': int.tryParse(_nombre.text.trim()) ?? 0,
          }));
      if (!mounted) return;
      final reste = (r['reste'] as num?)?.toInt() ?? 0;
      afficherMessage(context, reste > 0 ? 'Envoi enregistré. Il reste $reste colis.' : 'Envoi enregistré.');
      Navigator.of(context).pop(true);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Enregistrement suivi')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          DropdownButtonFormField<String>(
            value: _lignes.any((l) => '${l['ident_ligne']}' == _ligne) ? _ligne : null,
            decoration: const InputDecoration(labelText: 'Ligne'),
            items: [
              for (final l in _lignes)
                DropdownMenuItem(value: '${l['ident_ligne']}', child: Text('${l['nom_ligne']}')),
            ],
            onChanged: (v) => _choisirLigne(v),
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
          TextField(
            controller: _code,
            textCapitalization: TextCapitalization.characters,
            inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9A-Za-z-]'))],
            decoration: const InputDecoration(labelText: 'Code reçu'),
            onEditingComplete: _chercherRecu,
          ),
          if (_bagage != null) ...[
            const SizedBox(height: 8),
            Text(
              '${_bagage!['client']}  ·  ${_bagage!['nombre']} colis  ·  reste ${_bagage!['reste']}',
              style: const TextStyle(color: Couleurs.gris),
            ),
          ],
          const SizedBox(height: 12),
          DropdownButtonFormField<String>(
            value: _programmes.any((p) => '${p['code_progr']}' == _programme) ? _programme : null,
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
          TextField(
            controller: _nombre,
            keyboardType: TextInputType.number,
            inputFormatters: [FilteringTextInputFormatter.digitsOnly],
            decoration: const InputDecoration(labelText: 'Nombre à envoyer'),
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
                : const Text('Enregistrer'),
          ),
        ],
      ),
    );
  }
}
