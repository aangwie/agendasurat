import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/jadwal.dart';

/// Jadwal kegiatan beserta notifikasi WhatsApp di server.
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

  /// Opsi formulir: daftar pegawai peserta & status notifikasi.
  Future<JadwalMeta> meta() async {
    final json = await _api.get('/api/v1/jadwal-kegiatan/meta');
    return JadwalMeta.fromJson(json);
  }

  Future<JadwalKegiatan> create(Map<String, dynamic> payload) async {
    final json = await _api.post('/api/v1/jadwal-kegiatan', body: payload);
    return JadwalKegiatan.fromJson(asMap(json['data']));
  }

  Future<JadwalKegiatan> update(int id, Map<String, dynamic> payload) async {
    final json =
        await _api.put('/api/v1/jadwal-kegiatan/$id', body: payload);
    return JadwalKegiatan.fromJson(asMap(json['data']));
  }

  Future<String> remove(int id) async {
    final json = await _api.delete('/api/v1/jadwal-kegiatan/$id');
    return asStringOr(json['message'], 'Jadwal kegiatan berhasil dihapus.');
  }
}
