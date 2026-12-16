/// Konfigurasi dasar aplikasi.
class AppConfig {
  const AppConfig._();

  static const String appName = 'Agenda Surat';
  static const String appVersion = '1.0.9';
  static const int appVersionCode = 10;
  static const String tagline = 'Tata kelola surat & agenda kantor';

  /// Alamat server Laravel.
  ///
  /// Bawaan mengarah ke server hosting produksi. Alamat masih dapat diubah
  /// pada halaman masuk untuk pengujian lokal.
  ///
  /// - Emulator Android: `http://10.0.2.2:8000` (10.0.2.2 = komputer host).
  /// - Perangkat fisik: ganti dengan IP LAN komputer, mis. `http://192.168.1.10:8000`.
  /// - Server produksi: `https://agendasurat.mufind.net`.
  ///
  /// Nilai bawaan dapat diubah saat build:
  /// `flutter build apk --dart-define=API_BASE_URL=https://agendasurat.mufind.net`
  static const String defaultBaseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'https://agendasurat.mufind.net',
  );

  /// Prefix seluruh endpoint API.
  static const String apiPrefix = '/api/v1';

  static const Duration requestTimeout = Duration(seconds: 25);
}
