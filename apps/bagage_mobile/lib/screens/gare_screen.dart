import 'package:flutter/material.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../services/api_client.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import '../widgets/logo_rakieta.dart';

class GareScreen extends StatefulWidget {
  const GareScreen({super.key});

  @override
  State<GareScreen> createState() => _GareScreenState();
}

class _GareScreenState extends State<GareScreen> {
  GareBagage? _gare;
  bool _envoi = false;
  String? _erreur;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) context.read<UpdateService>().verifier(context, forcer: true);
    });
  }

  Future<void> _choisir(GareBagage gare, SousGare sg) async {
    setState(() {
      _envoi = true;
      _erreur = null;
    });
    try {
      await context.read<AppState>().choisirGare(gare.idengare, sg.idsousgare);
    } on ApiException catch (e) {
      if (mounted) setState(() => _erreur = e.message);
    } catch (e) {
      if (mounted) setState(() => _erreur = '$e');
    } finally {
      if (mounted) setState(() => _envoi = false);
    }
  }

  void _ouvrirGare(GareBagage gare) {
    final sous = gare.sousgares.where((s) => s.idsousgare > 0).toList();
    if (sous.length == 1) {
      _choisir(gare, sous.first);
      return;
    }
    setState(() {
      _gare = gare;
      _erreur = sous.isEmpty ? 'Aucune sous-gare pour ${gare.garenom}.' : null;
    });
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final gares = s.gares;
    return Scaffold(
      appBar: AppBar(
        title: Text(_gare == null ? 'Choisir la gare' : _gare!.garenom),
        leading: _gare != null
            ? IconButton(icon: const Icon(Icons.arrow_back), onPressed: _envoi ? null : () => setState(() => _gare = null))
            : null,
        actions: [
          IconButton(
            tooltip: 'Déconnexion',
            onPressed: _envoi ? null : () => s.deconnecter(),
            icon: const Icon(Icons.logout),
          ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.all(20),
          children: [
            const LogoRakieta(hauteur: 56),
            const SizedBox(height: 8),
            Text(s.nom, textAlign: TextAlign.center, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700)),
            const SizedBox(height: 4),
            Text(
              _gare == null ? 'Gare de travail' : 'Sous-gare',
              textAlign: TextAlign.center,
              style: const TextStyle(color: Couleurs.gris),
            ),
            if (_erreur != null) ...[
              const SizedBox(height: 16),
              Text(_erreur!, style: const TextStyle(color: Couleurs.rouge, fontSize: 15)),
            ],
            if (_envoi) ...[
              const SizedBox(height: 16),
              const Center(child: CircularProgressIndicator(color: Couleurs.bleu)),
            ],
            const SizedBox(height: 16),
            if (gares.isEmpty)
              const Card(
                child: Padding(
                  padding: EdgeInsets.all(16),
                  child: Text('Aucune gare bagage n\'est affectée à ce compte. Contactez l\'administrateur.'),
                ),
              )
            else if (_gare == null)
              ...gares.map((g) => _Carte(
                    titre: g.garenom,
                    sousTitre: g.sousgares.length == 1
                        ? g.sousgares.first.nomsousgare
                        : '${g.sousgares.length} sous-gare${g.sousgares.length > 1 ? 's' : ''}',
                    onTap: _envoi ? null : () => _ouvrirGare(g),
                  ))
            else
              ..._gare!.sousgares.where((sg) => sg.idsousgare > 0).map((sg) => _Carte(
                    titre: sg.nomsousgare,
                    sousTitre: _gare!.garenom,
                    onTap: _envoi ? null : () => _choisir(_gare!, sg),
                  )),
          ],
        ),
      ),
    );
  }
}

class _Carte extends StatelessWidget {
  const _Carte({required this.titre, required this.sousTitre, this.onTap});

  final String titre;
  final String sousTitre;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
        title: Text(titre, style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
        subtitle: sousTitre.isEmpty ? null : Text(sousTitre, style: const TextStyle(fontSize: 15)),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}
