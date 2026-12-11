import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/pegawai.dart';

/// Data pegawai (khusus administrator).
class PegawaiRepository {
  PegawaiRepository(this._api);

  final ApiClient _api;

  Future<PegawaiPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      '/api/v1/pegawai',
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return PegawaiPage.fromJson(json);
  }

  Future<PegawaiMeta> meta() async {
    final json = await _api.get('/api/v1/pegawai/meta');
    return PegawaiMeta.fromJson(json);
  }

  Future<Pegawai> create(Map<String, dynamic> payload) async {
    final json = await _api.post('/api/v1/pegawai', body: payload);
    return Pegawai.fromJson(asMap(json['data']));
  }

  Future<Pegawai> update(int id, Map<String, dynamic> payload) async {
    final json = await _api.put('/api/v1/pegawai/$id', body: payload);
    return Pegawai.fromJson(asMap(json['data']));
  }

  Future<String> remove(int id) async {
    final json = await _api.delete('/api/v1/pegawai/$id');
    return asStringOr(json['message'], 'Pegawai berhasil dihapus.');
  }
}
