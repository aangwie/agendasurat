import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/institution.dart';

/// Profil instansi (kop aplikasi).
class ProfileRepository {
  ProfileRepository(this._api);

  final ApiClient _api;

  Future<Institution> institution() async {
    final json = await _api.get('/api/v1/profil-instansi');
    return Institution.fromJson(asMap(json['institution']));
  }
}
