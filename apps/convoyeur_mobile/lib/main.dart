import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:provider/provider.dart';

import 'screens/accueil_screen.dart';
import 'screens/connexion_screen.dart';
import 'screens/mot_de_passe_screen.dart';
import 'screens/vente_screen.dart';
import 'services/app_state.dart';
import 'services/update_service.dart';
import 'theme.dart';
import 'widgets/logo_rakieta.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('fr_FR');
  await SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp]);
  runApp(const ConvoyeurApp());
}

class ConvoyeurApp extends StatefulWidget {
  const ConvoyeurApp({super.key});

  @override
  State<ConvoyeurApp> createState() => _ConvoyeurAppState();
}

class _ConvoyeurAppState extends State<ConvoyeurApp> with WidgetsBindingObserver {
  final _nav = GlobalKey<NavigatorState>();
  Timer? _veille;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _veille = Timer.periodic(const Duration(minutes: 15), (_) => _controlerMaj());
  }

  @override
  void dispose() {
    _veille?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _controlerMaj();
  }

  void _controlerMaj() {
    final ctx = _nav.currentContext;
    if (ctx == null || !ctx.mounted) return;
    final phase = ctx.read<AppState>().phase;
    if (phase == Phase.demarrage) return;
    ctx.read<UpdateService>().verifier(ctx);
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        ChangeNotifierProvider(create: (_) => AppState()..demarrer()),
        Provider(create: (_) => UpdateService()),
      ],
      child: MaterialApp(
        navigatorKey: _nav,
        title: 'Rakieta Convoyeur',
        debugShowCheckedModeBanner: false,
        theme: themeConvoyeur(),
        locale: const Locale('fr', 'FR'),
        supportedLocales: const [Locale('fr', 'FR')],
        localizationsDelegates: const [
          GlobalMaterialLocalizations.delegate,
          GlobalWidgetsLocalizations.delegate,
          GlobalCupertinoLocalizations.delegate,
        ],
        home: Consumer<AppState>(
          builder: (context, s, _) {
            if (s.erreurDemarrage != null) {
              return _Ecran(message: s.erreurDemarrage!);
            }
            switch (s.phase) {
              case Phase.demarrage:
                return const _Ecran();
              case Phase.connexion:
                return const ConnexionScreen();
              case Phase.motDePasse:
                return const MotDePasseScreen();
              case Phase.accueil:
                return const AccueilScreen();
              case Phase.vente:
                return const VenteScreen();
            }
          },
        ),
      ),
    );
  }
}

class _Ecran extends StatelessWidget {
  const _Ecran({this.message});

  final String? message;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: Colors.white,
      body: Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              const LogoRakieta(hauteur: 88),
              const SizedBox(height: 12),
              const Text('Rakieta Convoyeur',
                  style: TextStyle(fontSize: 22, fontWeight: FontWeight.w700, color: Couleurs.bleu)),
              const SizedBox(height: 20),
              if (message == null)
                const CircularProgressIndicator(color: Couleurs.bleu)
              else
                Text(message!, textAlign: TextAlign.center, style: const TextStyle(color: Couleurs.rouge)),
            ],
          ),
        ),
      ),
    );
  }
}
