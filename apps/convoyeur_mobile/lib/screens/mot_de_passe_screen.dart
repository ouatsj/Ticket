import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../theme.dart';
import '../widgets/logo_rakieta.dart';

class MotDePasseScreen extends StatefulWidget {
  const MotDePasseScreen({super.key});

  @override
  State<MotDePasseScreen> createState() => _MotDePasseScreenState();
}

class _MotDePasseScreenState extends State<MotDePasseScreen> {
  final _ancien = TextEditingController();
  final _nouveau = TextEditingController();
  final _confirmation = TextEditingController();
  bool _envoi = false;
  String? _erreur;

  @override
  void dispose() {
    _ancien.dispose();
    _nouveau.dispose();
    _confirmation.dispose();
    super.dispose();
  }

  Future<void> _valider() async {
    final s = context.read<AppState>();
    final n = _nouveau.text;
    String? err;
    if (n.length < 6) {
      err = 'Le mot de passe doit contenir au moins 6 caractères.';
    } else if (n != _confirmation.text) {
      err = 'La confirmation ne correspond pas.';
    } else if (n == _ancien.text) {
      err = 'Choisissez un mot de passe différent du mot de passe provisoire.';
    } else if (RegExp(r'^\d+$').hasMatch(n) && s.telephone.endsWith(n)) {
      err = 'Le mot de passe ne doit pas être votre numéro de téléphone.';
    }
    if (err != null) {
      setState(() => _erreur = err);
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      await s.changerMotDePasse(_ancien.text, n, _confirmation.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  Widget _champ(TextEditingController c, String label) => Padding(
        padding: const EdgeInsets.only(bottom: 16),
        child: TextField(
          controller: c,
          obscureText: true,
          style: const TextStyle(fontSize: 20),
          decoration: InputDecoration(labelText: label),
        ),
      );

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return PopScope(
      canPop: false,
      child: Scaffold(
        appBar: AppBar(
          title: const Text('Choisir mon mot de passe'),
          automaticallyImplyLeading: false,
          actions: [
            TextButton(
              onPressed: () => s.sessionExpiree(),
              child: const Text('Annuler', style: TextStyle(color: Colors.white)),
            ),
          ],
        ),
        body: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const Center(child: LogoRakieta(hauteur: 64)),
            const SizedBox(height: 16),
            Text('Bonjour ${s.nom}. Remplacez le mot de passe provisoire par votre mot de passe personnel.',
                style: const TextStyle(fontSize: 16)),
            const SizedBox(height: 8),
            const Text('6 caractères minimum, différent du provisoire et de votre numéro de téléphone.',
                style: TextStyle(color: Couleurs.gris)),
            const SizedBox(height: 24),
            _champ(_ancien, 'Mot de passe provisoire'),
            _champ(_nouveau, 'Nouveau mot de passe'),
            _champ(_confirmation, 'Confirmer le nouveau mot de passe'),
            if (_erreur != null) ...[
              Text(_erreur!, style: const TextStyle(color: Couleurs.rouge, fontSize: 15)),
              const SizedBox(height: 16),
            ],
            FilledButton(
              onPressed: _envoi ? null : _valider,
              child: _envoi
                  ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                  : const Text('Enregistrer'),
            ),
          ],
        ),
      ),
    );
  }
}
