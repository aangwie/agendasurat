import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/jadwal.dart';

/// Jadwal kegiatan (dibuat dari web, ditampilkan di aplikasi).
class JadwalRepository {
  JadwalRepository(this._api);

  final ApiClient _api;

  Future<JadwalPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      '/api/v1/jadwal-kegiatan',
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return JadwalPage.fromJson(json);
  }

  Future<JadwalKegiatan> find(int id) async {
    final json = await _api.get('/api/v1/jadwal-kegiatan/$id');
    return JadwalKegiatan.fromJson(asMap(json['data']));
  }
}
