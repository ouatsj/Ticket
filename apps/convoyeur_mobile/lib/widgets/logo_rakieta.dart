import 'package:flutter/material.dart';

class LogoRakieta extends StatelessWidget {
  const LogoRakieta({super.key, this.hauteur = 72});

  final double hauteur;

  @override
  Widget build(BuildContext context) {
    return Image.asset(
      'assets/branding/rakieta_logo.png',
      height: hauteur,
      fit: BoxFit.contain,
      filterQuality: FilterQuality.medium,
    );
  }
}
