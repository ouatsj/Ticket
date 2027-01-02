import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import '../widgets/logo_rakieta.dart';

class ConnexionScreen extends StatefulWidget {
  const ConnexionScreen({super.key});

  @override
  State<ConnexionScreen> createState() => _ConnexionScreenState();
}

class _ConnexionScreenState extends State<ConnexionScreen> {
  final _user = TextEditingController();
  final _mdp = TextEditingController();
  bool _envoi = false;
  bool _voir = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<UpdateService>().verifier(context, forcer: true);
    });
  }

  @override
  void dispose() {
    _user.dispose();
    _mdp.dispose();
    super.dispose();
  }

  Future<void> _connecter() async {
    if (_user.text.trim().isEmpty || _mdp.text.isEmpty) {
      setState(() => _erreur = 'Saisissez votre identifiant et votre mot de passe.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      await context.read<AppState>().connecter(_user.text.trim(), _mdp.text);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } catch (e) {
      if (mounted) setState(() => _erreur = '$e');
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 24),
            const LogoRakieta(hauteur: 84),
            const SizedBox(height: 8),
            const Text('Rakieta Bagage',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
            const SizedBox(height: 4),
            const Text('Connexion agent bagage (réseau requis)',
                textAlign: TextAlign.center, style: TextStyle(color: Couleurs.gris)),
            const SizedBox(height: 28),
            TextField(
              controller: _user,
              textInputAction: TextInputAction.next,
              autocorrect: false,
              style: const TextStyle(fontSize: 20),
              decoration: const InputDecoration(labelText: 'Identifiant', prefixIcon: Icon(Icons.person)),
            ),
            const SizedBox(height: 16),
            TextField(
              controller: _mdp,
              obscureText: !_voir,
              style: const TextStyle(fontSize: 20),
              onSubmitted: (_) => _connecter(),
              decoration: InputDecoration(
                labelText: 'Mot de passe',
                prefixIcon: const Icon(Icons.lock),
                suffixIcon: IconButton(
                  icon: Icon(_voir ? Icons.visibility_off : Icons.visibility),
                  onPressed: () => setState(() => _voir = !_voir),
                ),
              ),
            ),
            if (_erreur != null) ...[
              const SizedBox(height: 16),
              Text(_erreur!, style: const TextStyle(color: Couleurs.rouge, fontSize: 15)),
            ],
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _envoi ? null : _connecter,
              child: _envoi
                  ? const SizedBox(
                      width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                  : const Text('Se connecter'),
            ),
            const SizedBox(height: 12),
            TextButton(
              onPressed: _envoi
                  ? null
                  : () async {
                      try {
                        await context.read<AppState>().printer.ticketTest(context.read<AppState>().codeTerminal);
                        if (context.mounted) afficherMessage(context, 'Ticket de test envoyé à l\'imprimante.');
                      } catch (e) {
                        if (context.mounted) afficherMessage(context, '$e', erreur: true);
                      }
                    },
              child: const Text('Tester l\'imprimante'),
            ),
            TextButton(
              onPressed: _envoi
                  ? null
                  : () => context.read<UpdateService>().verifier(context, signalerAJour: true, forcer: true),
              child: const Text('Vérifier la mise à jour'),
            ),
            const SizedBox(height: 16),
            const Text('Même identifiant et mot de passe que le guichet.',
                textAlign: TextAlign.center, style: TextStyle(color: Couleurs.gris)),
          ],
        ),
      ),
    );
  }
}
