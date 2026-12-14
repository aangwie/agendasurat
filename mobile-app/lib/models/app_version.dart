import '../core/config/app_config.dart';
import '../core/utils/json_utils.dart';

/// Informasi rilis aplikasi Android dari server.
class AppVersionInfo {
  const AppVersionInfo({
    required this.version,
    required this.versionCode,
    required this.minVersionCode,
    required this.mandatory,
    required this.message,
    required this.downloads,
  });

  factory AppVersionInfo.fromJson(Map<String, dynamic> json) {
    return AppVersionInfo(
      version: asStringOr(json['version'], '0.0.0'),
      versionCode: asIntOr(json['version_code'], 0),
      minVersionCode: asIntOr(json['min_version_code'], 0),
      mandatory: asBool(json['mandatory']),
      message: asStringOr(
        json['message'],
        'Versi terbaru aplikasi tersedia. Perbarui aplikasi Anda.',
      ),
      downloads: asMapList(json['downloads'])
          .map(AppDownloadLink.fromJson)
          .toList(),
    );
  }

  final String version;
  final int versionCode;
  final int minVersionCode;
  final bool mandatory;
  final String message;
  final List<AppDownloadLink> downloads;

  /// Apakah versi terpasang lebih lama dari versi minimum server?
  bool get requiresUpdate {
    final minimum = minVersionCode > 0 ? minVersionCode : versionCode;
    return AppConfig.appVersionCode < minimum;
  }
}

/// Tautan unduhan APK untuk satu arsitektur/versi Android.
class AppDownloadLink {
  const AppDownloadLink({
    required this.label,
    required this.abi,
    required this.url,
  });

  factory AppDownloadLink.fromJson(Map<String, dynamic> json) {
    return AppDownloadLink(
      label: asStringOr(json['label'], 'Android'),
      abi: asStringOr(json['abi'], ''),
      url: asStringOr(json['url'], ''),
    );
  }

  final String label;
  final String abi;
  final String url;
}
