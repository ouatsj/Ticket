import 'package:flutter/material.dart';

class Couleurs {
  static const bleu = Color(0xFF0B3D91);
  static const rouge = Color(0xFFE31E24);
  static const orange = Color(0xFFC77800);
  static const vert = Color(0xFF1B7F3B);
  static const fond = Color(0xFFF4F6F8);
  static const texte = Color(0xFF1A1C1E);
  static const gris = Color(0xFF5C6370);
}

ThemeData themeBagage() {
  final base = ThemeData(
    useMaterial3: true,
    colorScheme: ColorScheme.fromSeed(seedColor: Couleurs.bleu),
    scaffoldBackgroundColor: Couleurs.fond,
  );
  return base.copyWith(
    appBarTheme: const AppBarTheme(
      backgroundColor: Couleurs.bleu,
      foregroundColor: Colors.white,
      elevation: 0,
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        backgroundColor: Couleurs.bleu,
        disabledBackgroundColor: const Color(0xFFB7BDC7),
        disabledForegroundColor: Colors.white,
        minimumSize: const Size.fromHeight(52),
        textStyle: const TextStyle(fontSize: 17, fontWeight: FontWeight.w700),
      ),
    ),
    inputDecorationTheme: const InputDecorationTheme(
      border: OutlineInputBorder(),
      filled: true,
      fillColor: Colors.white,
    ),
  );
}

void afficherMessage(BuildContext context, String message, {bool erreur = false}) {
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(
      content: Text(message, style: const TextStyle(fontSize: 16)),
      backgroundColor: erreur ? Couleurs.rouge : Couleurs.vert,
      duration: Duration(seconds: erreur ? 5 : 2),
    ));
}
