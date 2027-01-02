import 'package:flutter/material.dart';

import '../services/printer.dart';
import '../theme.dart';

/// Premier test : liste les imprimantes POS, enregistre le choix, puis l'app le reprend seule.
Future<bool> choisirImprimante(BuildContext context, TicketPrinter printer) async {
  final choisi = await showDialog<bool>(
    context: context,
    barrierDismissible: false,
    builder: (ctx) => _DialogueImprimante(printer: printer),
  );
  await printer.reprendreEcran();
  return choisi == true;
}

Future<void> testerEtChoisirImprimante(BuildContext context, TicketPrinter printer, String codeTerminal) async {
  try {
    final deja = await printer.configuree();
    if (!deja) {
      if (!context.mounted) return;
      final ok = await choisirImprimante(context, printer);
      if (!ok) return;
    }
    try {
      await printer.ticketTest(codeTerminal);
      if (context.mounted) afficherMessage(context, 'Ticket de test envoyé à l\'imprimante.');
    } catch (e) {
      if (context.mounted) afficherMessage(context, '$e', erreur: true);
      if (!deja || !context.mounted) return;
      final ok = await choisirImprimante(context, printer);
      if (!ok || !context.mounted) return;
      await printer.ticketTest(codeTerminal);
      if (context.mounted) afficherMessage(context, 'Ticket de test envoyé à l\'imprimante.');
    }
  } catch (e) {
    if (context.mounted) afficherMessage(context, '$e', erreur: true);
  }
}

class _DialogueImprimante extends StatefulWidget {
  const _DialogueImprimante({required this.printer});

  final TicketPrinter printer;

  @override
  State<_DialogueImprimante> createState() => _DialogueImprimanteState();
}

class _DialogueImprimanteState extends State<_DialogueImprimante> {
  bool _charge = true;
  String? _erreur;
  int _papierMm = 58;
  List<ImprimanteVue> _liste = [];

  @override
  void initState() {
    super.initState();
    _charger();
  }

  Future<void> _charger() async {
    setState(() {
      _charge = true;
      _erreur = null;
    });
    try {
      final liste = await widget.printer.lister();
      if (!mounted) return;
      setState(() {
        _liste = liste;
        _charge = false;
        if (liste.isEmpty) {
          _erreur = 'Aucune imprimante trouvée. Allumez-la, branchez-la en USB, ou appairez-la dans les réglages Bluetooth, puis actualisez.';
        }
      });
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _charge = false;
        _erreur = '$e';
      });
    }
  }

  Future<void> _prendre(ImprimanteVue imprimante) async {
    setState(() => _charge = true);
    try {
      await widget.printer.enregistrer(imprimante, papierMm: _papierMm);
      if (mounted) Navigator.pop(context, true);
    } catch (e) {
      if (!mounted) return;
      setState(() {
        _charge = false;
        _erreur = '$e';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Choisir l\'imprimante POS'),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Ce choix est gardé. Les tickets suivants s\'impriment tout seuls.'),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              children: [
                ChoiceChip(
                  label: const Text('Papier 58 mm'),
                  selected: _papierMm == 58,
                  onSelected: _charge ? null : (_) => setState(() => _papierMm = 58),
                ),
                ChoiceChip(
                  label: const Text('Papier 80 mm'),
                  selected: _papierMm == 80,
                  onSelected: _charge ? null : (_) => setState(() => _papierMm = 80),
                ),
              ],
            ),
            const SizedBox(height: 12),
            if (_charge) const Padding(padding: EdgeInsets.all(16), child: Center(child: CircularProgressIndicator())),
            if (_erreur != null) Text(_erreur!, style: const TextStyle(color: Couleurs.rouge)),
            if (!_charge)
              ConstrainedBox(
                constraints: const BoxConstraints(maxHeight: 280),
                child: ListView(
                  shrinkWrap: true,
                  children: [
                    for (final i in _liste)
                      ListTile(
                        leading: const Icon(Icons.print),
                        title: Text(i.nom),
                        subtitle: Text(i.detail),
                        onTap: () => _prendre(i),
                      ),
                  ],
                ),
              ),
          ],
        ),
      ),
      actions: [
        TextButton(onPressed: _charge ? null : () => Navigator.pop(context, false), child: const Text('Annuler')),
        TextButton(onPressed: _charge ? null : _charger, child: const Text('Actualiser')),
      ],
    );
  }
}
