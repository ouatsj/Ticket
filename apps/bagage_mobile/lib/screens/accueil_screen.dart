import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../format.dart';
import '../models.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import 'bordereaux_screen.dart';
import 'compte_screen.dart';
import 'envois_screen.dart';
import 'facturer_hub_screen.dart';

class AccueilScreen extends StatefulWidget {
  const AccueilScreen({super.key});

  @override
  State<AccueilScreen> createState() => _AccueilScreenState();
}

class _AccueilScreenState extends State<AccueilScreen> {
  bool _chargement = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    _actualiser();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<UpdateService>().verifier(context, forcer: true);
    });
  }

  Future<void> _actualiser() async {
    setState(() {
      _chargement = true;
      _erreur = null;
    });
    try {
      await context.read<AppState>().rafraichirAccueil();
    } on ApiException catch (e) {
      if (mounted && e.status != 401) setState(() => _erreur = e.message);
    } catch (e) {
      if (mounted) setState(() => _erreur = '$e');
    } finally {
      if (mounted) setState(() => _chargement = false);
    }
  }

  Future<void> _menu(String choix) async {
    final s = context.read<AppState>();
    if (choix == 'gare') {
      try {
        await s.ouvrirChoixGare();
      } on ApiException catch (e) {
        if (mounted && e.status != 401) afficherMessage(context, e.message, erreur: true);
      }
    } else if (choix == 'maj') {
      await context.read<UpdateService>().verifier(context, signalerAJour: true, forcer: true);
    } else if (choix == 'deconnexion') {
      await s.deconnecter();
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final a = s.accueil;
    return Scaffold(
      appBar: AppBar(
        title: const Text('Rakieta Bagage'),
        actions: [
          IconButton(tooltip: 'Actualiser', onPressed: _chargement ? null : _actualiser, icon: const Icon(Icons.refresh)),
          PopupMenuButton<String>(
            onSelected: _menu,
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'gare', child: Text('Changer de gare')),
              PopupMenuItem(value: 'maj', child: Text('Mise à jour')),
              PopupMenuItem(value: 'deconnexion', child: Text('Déconnexion')),
            ],
          ),
        ],
      ),
      body: a == null
          ? const Center(child: CircularProgressIndicator(color: Couleurs.bleu))
          : RefreshIndicator(
              onRefresh: _actualiser,
              child: AccueilVue(
                accueil: a,
                chargement: _chargement,
                erreur: _erreur,
                onFacturer: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const FacturerHubScreen()));
                  if (mounted) _actualiser();
                },
                onEnvois: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const EnvoisScreen()));
                },
                onBordereaux: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const BordereauxScreen()));
                },
                onCompte: () async {
                  await Navigator.of(context).push(MaterialPageRoute(builder: (_) => const CompteScreen()));
                  if (mounted) _actualiser();
                },
              ),
            ),
    );
  }
}

class AccueilVue extends StatelessWidget {
  const AccueilVue({
    super.key,
    required this.accueil,
    this.chargement = false,
    this.erreur,
    required this.onFacturer,
    required this.onEnvois,
    required this.onBordereaux,
    required this.onCompte,
  });

  final AccueilBagage accueil;
  final bool chargement;
  final String? erreur;
  final VoidCallback onFacturer;
  final VoidCallback onEnvois;
  final VoidCallback onBordereaux;
  final VoidCallback onCompte;

  @override
  Widget build(BuildContext context) {
    return ListView(
      padding: const EdgeInsets.all(20),
      children: [
        Text(accueil.nomAgent, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: Couleurs.bleu)),
        Text(
          [
            if (accueil.garenom.isNotEmpty) accueil.garenom,
            if (accueil.nomsousgare.isNotEmpty) accueil.nomsousgare,
            if (accueil.codeTerminal.isNotEmpty) 'Terminal ${accueil.codeTerminal}',
          ].join(' · '),
          style: const TextStyle(color: Couleurs.gris, fontSize: 15),
        ),
        const SizedBox(height: 16),
        Card(
          color: Colors.white,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                const Text('RECETTE BAGAGE', style: TextStyle(color: Couleurs.gris, fontWeight: FontWeight.w600)),
                const SizedBox(height: 4),
                Text(fcfa(accueil.recette),
                    style: const TextStyle(fontSize: 32, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
                if (chargement) const Padding(padding: EdgeInsets.only(top: 8), child: LinearProgressIndicator()),
              ],
            ),
          ),
        ),
        if (erreur != null) ...[
          const SizedBox(height: 12),
          Text(erreur!, style: const TextStyle(color: Couleurs.rouge)),
        ],
        if (!accueil.facturationAutorisee) ...[
          const SizedBox(height: 12),
          Card(
            color: const Color(0xFFFFF4E0),
            child: Padding(
              padding: const EdgeInsets.all(12),
              child: Text(accueil.motifBlocage, style: const TextStyle(fontSize: 15)),
            ),
          ),
        ],
        for (final alerte in accueil.alertes) ...[
          const SizedBox(height: 12),
          Card(
            color: const Color(0xFFFFF4E0),
            child: Padding(padding: const EdgeInsets.all(12), child: Text(alerte)),
          ),
        ],
        const SizedBox(height: 20),
        _Bouton(
          libelle: 'Facturer',
          icone: Icons.receipt_long,
          onPressed: accueil.facturationAutorisee ? onFacturer : null,
        ),
        const SizedBox(height: 12),
        _Bouton(libelle: 'Envois', icone: Icons.local_shipping, onPressed: onEnvois),
        const SizedBox(height: 12),
        _Bouton(libelle: 'Bordereaux', icone: Icons.history, onPressed: onBordereaux),
        const SizedBox(height: 12),
        _Bouton(libelle: 'Compte', icone: Icons.account_balance_wallet, onPressed: onCompte),
      ],
    );
  }
}

class _Bouton extends StatelessWidget {
  const _Bouton({required this.libelle, required this.icone, this.onPressed});

  final String libelle;
  final IconData icone;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return FilledButton(
      onPressed: onPressed,
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(64),
        alignment: Alignment.centerLeft,
        padding: const EdgeInsets.symmetric(horizontal: 20),
      ),
      child: Row(
        children: [
          Icon(icone),
          const SizedBox(width: 12),
          Text(libelle),
        ],
      ),
    );
  }
}
