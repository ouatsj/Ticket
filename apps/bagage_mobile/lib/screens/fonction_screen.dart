import 'package:flutter/material.dart';

class FonctionScreen extends StatelessWidget {
  const FonctionScreen({super.key, required this.titre, required this.detail});

  final String titre;
  final String detail;

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: Text(titre)),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: Text(detail, style: const TextStyle(fontSize: 18)),
      ),
    );
  }
}
