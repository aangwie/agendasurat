import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/app_version.dart';

/// Pemeriksaan versi aplikasi Android ke server.
class AppVersionRepository {
  AppVersionRepository(this._api);

  final ApiClient _api;

  Future<AppVersionInfo> fetch() async {
    final json = await _api.get('/api/v1/app-version');
    return AppVersionInfo.fromJson(asMap(json['data']));
  }
}
