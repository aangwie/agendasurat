import '../core/api/api_client.dart';
import '../models/classification.dart';

/// Klasifikasi surat (Permendagri 83/2022).
class ClassificationRepository {
  ClassificationRepository(this._api);

  final ApiClient _api;

  Future<ClassificationPage> fetch({
    String scope = 'pemda',
    String search = '',
    int page = 1,
    int perPage = 25,
  }) async {
    final json = await _api.get(
      '/api/v1/klasifikasi',
      query: <String, dynamic>{
        'scope': scope,
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return ClassificationPage.fromJson(json);
  }
}
