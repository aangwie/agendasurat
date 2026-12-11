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

  /// Perbarui profil instansi (khusus administrator).
  Future<Institution> updateInstitution({
    required String governmentName,
    required String institutionName,
    String? address,
    String? website,
    String? email,
    String? logoPath,
  }) async {
    final json = await _api.multipart(
      'POST',
      '/api/v1/profil-instansi',
      fields: <String, dynamic>{
        'government_name': governmentName,
        'institution_name': institutionName,
        'address': address ?? '',
        'website': website ?? '',
        'email': email ?? '',
      },
      files: logoPath == null
          ? const <String, String>{}
          : <String, String>{'logo': logoPath},
    );

    return Institution.fromJson(asMap(json['institution']));
  }
}
