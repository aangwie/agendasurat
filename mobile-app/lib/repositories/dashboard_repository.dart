import '../core/api/api_client.dart';
import '../models/app_meta.dart';
import '../models/dashboard_data.dart';

/// Data beranda.
class DashboardRepository {
  DashboardRepository(this._api);

  final ApiClient _api;

  Future<DashboardData> fetch() async {
    final json = await _api.get('/api/v1/dashboard');
    return DashboardData.fromJson(json);
  }
}

/// Pilihan isian formulir.
class MetaRepository {
  MetaRepository(this._api);

  final ApiClient _api;

  Future<AppMeta> fetch() async {
    try {
      final json = await _api.get('/api/v1/meta');
      return AppMeta.fromJson(json);
    } catch (_) {
      // Aplikasi tetap dapat dipakai dengan pilihan bawaan bila offline.
      return AppMeta.empty;
    }
  }
}
