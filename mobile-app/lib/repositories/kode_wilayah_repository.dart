import '../core/api/api_client.dart';
import '../models/kode_wilayah.dart';

/// Kode Wilayah Kearsipan (baca saja).
class KodeWilayahRepository {
  KodeWilayahRepository(this._api);

  final ApiClient _api;

  Future<KodeWilayahPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 25,
  }) async {
    final json = await _api.get(
      '/api/v1/kode-wilayah',
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return KodeWilayahPage.fromJson(json);
  }
}
