import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:provider/provider.dart';

import '../models.dart';
import '../services/app_state.dart';
import '../services/update_service.dart';
import '../theme.dart';
import '../widgets/logo_rakieta.dart';
import 'synchro_screen.dart';

class VenteScreen extends StatefulWidget {
  const VenteScreen({super.key});

  @override
  State<VenteScreen> createState() => _VenteScreenState();
}

class _VenteScreenState extends State<VenteScreen> {
  bool _occupe = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      context.read<UpdateService>().verifier(context, forcer: true);
    });
  }

  Future<void> _action(Future<void> Function() f, {String? succes}) async {
    if (_occupe) return;
    setState(() => _occupe = true);
    try {
      await f();
      if (succes != null && mounted) afficherMessage(context, succes);
    } on VenteRefusee catch (e) {
      if (mounted) afficherMessage(context, e.message, erreur: true);
    } catch (e) {
      if (mounted) afficherMessage(context, '$e', erreur: true);
    } finally {
      if (mounted) setState(() => _occupe = false);
    }
  }

  void _vendre(Destination d) {
    final s = context.read<AppState>();
    _action(() async {
      final v = await s.vendre(d);
      if (mounted) afficherMessage(context, '${v.libelle} · ${fcfa(v.prix)} · ${v.numero}');
    });
  }

  void _detail() {
    final s = context.read<AppState>();
    final recap = recapVentes(s.ventes);
    showModalBottomSheet<void>(
      context: context,
      isScrollControlled: true,
      builder: (ctx) => DraggableScrollableSheet(
        expand: false,
        initialChildSize: 0.7,
        builder: (_, sc) => ListView(
          controller: sc,
          padding: const EdgeInsets.all(16),
          children: [
            const Text('Ventes du départ', style: TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
            const SizedBox(height: 8),
            for (final r in recap)
              ListTile(
                dense: true,
                title: Text(r.libelle),
                subtitle: Text('${r.nb} × ${fcfa(r.prix)}'),
                trailing: Text(fcfa(r.total), style: const TextStyle(fontWeight: FontWeight.w700)),
              ),
            const Divider(),
            ListTile(
              title: Text('${s.nbVendus} ticket(s)', style: const TextStyle(fontWeight: FontWeight.w700)),
              trailing: Text(fcfa(s.totalVendu), style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
            ),
            const Divider(),
            for (final v in s.ventes.reversed)
              ListTile(
                dense: true,
                title: Text(v.numero),
                subtitle: Text('${DateFormat('HH:mm').format(v.venduLe)} · ${v.libelle}${v.reimpressions > 0 ? ' · réimprimé ${v.reimpressions}×' : ''}'),
                trailing: Text(fcfa(v.prix)),
              ),
          ],
        ),
      ),
    );
  }

  Future<void> _menu(String choix) async {
    final s = context.read<AppState>();
    if (choix == 'abandon') {
      final ok = await showDialog<bool>(
        context: context,
        builder: (ctx) => AlertDialog(
          title: const Text('Changer de départ ?'),
          content: const Text('Aucun ticket n\'est vendu sur ce programme. Il sera abandonné et vous pourrez en charger un autre (réseau requis).'),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Non')),
            TextButton(onPressed: () => Navigator.pop(ctx, true), child: const Text('Oui')),
          ],
        ),
      );
      if (ok == true) _action(s.abandonnerDepart);
    }
  }

  @override
  Widget build(BuildContext context) {
    final s = context.watch<AppState>();
    final ch = s.chargement;
    if (ch == null) return const Scaffold(body: Center(child: CircularProgressIndicator()));
    final alerte = s.alertePlafond;
    final destinations = ch.destinations;

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, _) {
        if (!didPop) {
          afficherMessage(
            context,
            s.ventes.isEmpty
                ? 'Départ chargé : changez de programme seulement s\'il n\'y a encore aucune vente.'
                : 'Une vente a été faite : faites l\'arrêt de compte avant de changer de programme.',
          );
        }
      },
      child: Scaffold(
        appBar: AppBar(
          title: Row(children: [
            const LogoRakieta(hauteur: 28),
            const SizedBox(width: 8),
            Expanded(
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text('${ch.heure} · ${ch.ligne}', style: const TextStyle(fontSize: 17)),
                Text('Hors ligne · ${s.codeTerminal} · ${ch.codeProgr}', style: const TextStyle(fontSize: 12, color: Colors.white70)),
              ]),
            ),
          ]),
          actions: [
            if (s.ventes.isEmpty)
              PopupMenuButton<String>(
                onSelected: _menu,
                itemBuilder: (_) => const [PopupMenuItem(value: 'abandon', child: Text('Changer de programme'))],
              ),
          ],
        ),
        body: Column(
          children: [
            Container(
              color: Colors.white,
              padding: const EdgeInsets.fromLTRB(16, 12, 16, 12),
              child: Row(children: [
                Expanded(
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Text('${s.nbVendus} ticket(s)', style: const TextStyle(fontSize: 16, color: Couleurs.gris)),
                    Text(fcfa(s.totalVendu), style: const TextStyle(fontSize: 28, fontWeight: FontWeight.w800, color: Couleurs.bleu)),
                  ]),
                ),
                if (ch.placesRestantes != null)
                  Column(crossAxisAlignment: CrossAxisAlignment.end, children: [
                    const Text('Places au chargement', style: TextStyle(fontSize: 12, color: Couleurs.gris)),
                    Text('${ch.placesRestantes}', style: const TextStyle(fontSize: 20, fontWeight: FontWeight.w700)),
                  ]),
              ]),
            ),
            if (alerte != null)
              Container(
                width: double.infinity,
                color: Couleurs.orange,
                padding: const EdgeInsets.all(10),
                child: Text(alerte, style: const TextStyle(color: Colors.white, fontWeight: FontWeight.w600)),
              ),
            Expanded(
              child: GridView.builder(
                padding: const EdgeInsets.all(12),
                gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
                  crossAxisCount: 2,
                  mainAxisSpacing: 12,
                  crossAxisSpacing: 12,
                  childAspectRatio: 1.25,
                ),
                itemCount: destinations.length,
                itemBuilder: (_, i) {
                  final d = destinations[i];
                  final terminus = d.type == 'terminus';
                  return Material(
                    color: terminus ? Couleurs.bleu : Colors.white,
                    borderRadius: BorderRadius.circular(14),
                    elevation: 2,
                    child: InkWell(
                      borderRadius: BorderRadius.circular(14),
                      onTap: _occupe ? null : () => _vendre(d),
                      child: Padding(
                        padding: const EdgeInsets.all(10),
                        child: Column(
                          mainAxisAlignment: MainAxisAlignment.center,
                          children: [
                            Text(d.libelle,
                                textAlign: TextAlign.center,
                                maxLines: 2,
                                overflow: TextOverflow.ellipsis,
                                style: TextStyle(
                                  fontSize: 19,
                                  fontWeight: FontWeight.w800,
                                  color: terminus ? Colors.white : Couleurs.texte,
                                )),
                            const SizedBox(height: 6),
                            Text(fcfa(d.prix),
                                style: TextStyle(
                                  fontSize: 22,
                                  fontWeight: FontWeight.w700,
                                  color: terminus ? Colors.white : Couleurs.bleu,
                                )),
                          ],
                        ),
                      ),
                    ),
                  );
                },
              ),
            ),
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.fromLTRB(12, 0, 12, 12),
                child: Row(children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(52)),
                      onPressed: _occupe || s.ventes.isEmpty
                          ? null
                          : () => _action(s.reimprimerDernier, succes: 'Dernier ticket réimprimé.'),
                      icon: const Icon(Icons.print),
                      label: const Text('Réimprimer'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton.icon(
                      style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(52)),
                      onPressed: _detail,
                      icon: const Icon(Icons.list_alt),
                      label: const Text('Détail'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    flex: 2,
                    child: FilledButton.icon(
                      style: FilledButton.styleFrom(backgroundColor: Couleurs.vert),
                      onPressed: _occupe
                          ? null
                          : () => Navigator.of(context).push(
                                MaterialPageRoute(builder: (_) => SynchroScreen(idChargement: ch.idChargement)),
                              ),
                      icon: const Icon(Icons.cloud_upload),
                      label: const Text('Passer en ligne'),
                    ),
                  ),
                ]),
              ),
            ),
          ],
        ),
      ),
    );
  }
}
