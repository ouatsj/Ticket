class AppConfig {
  static const apiBase = String.fromEnvironment(
    'CONVOYEUR_API_BASE',
    defaultValue: 'https://ticket.rakietabus.com/api/convoyeur',
  );

  static const updateUrl = String.fromEnvironment(
    'CONVOYEUR_UPDATE_URL',
    defaultValue: 'https://ticket.rakietabus.com/assets/convoyeur/app/version.json',
  );

  /// Terminal sans imprimante Sunmi (tests) : la vente est enregistrée sans impression.
  static const allowNoPrinter = bool.fromEnvironment('CONVOYEUR_SANS_IMPRIMANTE');

  static const clientDefaut = 'PARTICULIER';
}
