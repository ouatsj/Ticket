import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:provider/provider.dart';

import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import '../widgets/choisir_imprimante.dart';
import '../widgets/logo_rakieta.dart';

class ConnexionScreen extends StatefulWidget {
  const ConnexionScreen({super.key});

  @override
  State<ConnexionScreen> createState() => _ConnexionScreenState();
}

class _ConnexionScreenState extends State<ConnexionScreen> {
  final _tel = TextEditingController();
  final _mdp = TextEditingController();
  bool _envoi = false;
  bool _voir = false;
  String? _erreur;
  String? _codeTerminal;
  bool? _terminalValide;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<AppState>().printer.preparer();
      context.read<UpdateService>().verifier(context, forcer: true);
      _declarerTerminal();
    });
  }

  Future<void> _declarerTerminal() async {
    final s = context.read<AppState>();
    if (s.deviceId.isEmpty) return;
    try {
      final r = await s.api.declarer(s.deviceId);
      final terminal = Map<String, dynamic>.from(r['terminal'] as Map);
      if (!mounted) return;
      setState(() {
        _codeTerminal = '${terminal['code'] ?? ''}';
        _terminalValide = terminal['valide'] == true;
      });
    } catch (_) {
      // Sans réseau, la connexion affichera l'erreur au moment de l'envoi.
    }
  }

  @override
  void dispose() {
    _tel.dispose();
    _mdp.dispose();
    super.dispose();
  }

  Future<void> _testerImprimante() async {
    final s = context.read<AppState>();
    await testerEtChoisirImprimante(context, s.printer, s.codeTerminal);
  }

  Future<void> _connecter() async {
    if (_tel.text.trim().isEmpty || _mdp.text.isEmpty) {
      setState(() => _erreur = 'Saisissez votre téléphone et votre mot de passe.');
      return;
    }
    setState(() {
      _envoi = true;
      _erreur = null;
      _codeTerminal = null;
    });
    try {
      await context.read<AppState>().connecter(_tel.text.trim(), _mdp.text);
    } on ApiException catch (e) {
      setState(() {
        _erreur = e.message;
        if (e.code == 'terminal_inactif') _codeTerminal = '${e.data['code_terminal'] ?? ''}';
      });
    } catch (e) {
      setState(() => _erreur = '$e');
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    return Scaffold(
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(24),
          children: [
            const SizedBox(height: 24),
            const LogoRakieta(hauteur: 84),
            const SizedBox(height: 8),
            const Text('Rakieta Convoyeur',
                textAlign: TextAlign.center,
                style: TextStyle(fontSize: 24, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
            const SizedBox(height: 4),
            const Text('Connexion (réseau requis)', textAlign: TextAlign.center, style: TextStyle(color: Couleurs.gris)),
            if (s.chargement != null) ...[
              const SizedBox(height: 16),
              const Card(
                color: Color(0xFFFFF4E0),
                child: Padding(
                  padding: EdgeInsets.all(12),
                  child: Text('Session expirée. Vos ventes sont conservées sur le terminal : reconnectez-vous pour les envoyer.'),
                ),
              ),
            ],
            const SizedBox(height: 28),
            TextField(
              controller: _tel,
              keyboardType: TextInputType.phone,
              inputFormatters: [FilteringTextInputFormatter.allow(RegExp(r'[0-9 +]'))],
              style: const TextStyle(fontSize: 20),
              decoration: const InputDecoration(labelText: 'Numéro de téléphone', prefixIcon: Icon(Icons.phone)),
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
            if (_codeTerminal != null && _codeTerminal!.isNotEmpty) ...[
              const SizedBox(height: 12),
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(children: [
                    Text(_terminalValide == true
                        ? 'Terminal validé. Vous pouvez vous connecter.'
                        : 'Terminal en attente de validation par l\'administrateur.'),
                    const SizedBox(height: 8),
                    const Text('Code de ce terminal :'),
                    const SizedBox(height: 8),
                    Text(_codeTerminal!, style: const TextStyle(fontSize: 34, fontWeight: FontWeight.w800, letterSpacing: 4)),
                  ]),
                ),
              ),
            ],
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _envoi ? null : _connecter,
              child: _envoi
                  ? const SizedBox(width: 24, height: 24, child: CircularProgressIndicator(color: Colors.white, strokeWidth: 3))
                  : const Text('Se connecter'),
            ),
            const SizedBox(height: 12),
            TextButton(
              onPressed: _envoi ? null : _testerImprimante,
              child: const Text('Tester l\'imprimante'),
            ),
            const SizedBox(height: 8),
            const Text('Mot de passe oublié : demandez à l\'administrateur de le réinitialiser.',
                textAlign: TextAlign.center, style: TextStyle(color: Couleurs.gris)),
          ],
        ),
      ),
    );
  }
}
