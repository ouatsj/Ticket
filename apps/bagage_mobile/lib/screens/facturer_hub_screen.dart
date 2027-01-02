import 'package:flutter/material.dart';

import '../theme.dart';
import 'facture_ligne_screen.dart';
import 'facture_ticket_screen.dart';
import 'liste_jour_screen.dart';

class FacturerHubScreen extends StatelessWidget {
  const FacturerHubScreen({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Facturer')),
      body: ListView(
        padding: const EdgeInsets.all(20),
        children: [
          _Bouton(
            titre: 'Bagages avec ticket',
            sous: 'Facturation à partir du code ticket',
            onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const FactureTicketScreen())),
          ),
          _Bouton(
            titre: 'Bagages envoi',
            sous: 'Expédition suivie, destinataire',
            onTap: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const FactureLigneScreen(envoi: true)),
            ),
          ),
          _Bouton(
            titre: 'Ticket non facturé',
            sous: 'Enregistrement sans frais',
            onTap: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const FactureTicketScreen(nonFacture: true)),
            ),
          ),
          _Bouton(
            titre: 'Autres facturations',
            sous: 'Sans ticket, client expéditeur',
            onTap: () => Navigator.push(
              context,
              MaterialPageRoute(builder: (_) => const FactureLigneScreen(envoi: false)),
            ),
          ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => const ListeJourScreen())),
            icon: const Icon(Icons.list_alt),
            label: const Text('Bagages du jour'),
            style: OutlinedButton.styleFrom(minimumSize: const Size.fromHeight(52)),
          ),
        ],
      ),
    );
  }
}

class _Bouton extends StatelessWidget {
  const _Bouton({required this.titre, required this.sous, required this.onTap});

  final String titre;
  final String sous;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    return Card(
      margin: const EdgeInsets.only(bottom: 12),
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 10),
        title: Text(titre, style: const TextStyle(fontSize: 18, fontWeight: FontWeight.w700, color: Couleurs.bleu)),
        subtitle: Text(sous),
        trailing: const Icon(Icons.chevron_right),
        onTap: onTap,
      ),
    );
  }
}
