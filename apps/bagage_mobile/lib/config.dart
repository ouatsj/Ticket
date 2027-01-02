class AppConfig {
  /// Staging par défaut. Production : `--dart-define=BAGAGE_API_BASE=https://ticket.rakietabus.com/api/bagage`
  static const apiBase = String.fromEnvironment(
    'BAGAGE_API_BASE',
    defaultValue: 'https://essaiticket.rakietabus.com/api/bagage',
  );

  /// Terminal sans imprimante Sunmi : le bagage est enregistré sans reçu papier.
  static const allowNoPrinter = bool.fromEnvironment('BAGAGE_SANS_IMPRIMANTE');

  static const updateUrl = String.fromEnvironment(
    'BAGAGE_UPDATE_URL',
    defaultValue: 'https://essaiticket.rakietabus.com/assets/bagage/app/version.json',
  );
}
