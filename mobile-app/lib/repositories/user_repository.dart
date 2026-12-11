import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/user_account.dart';

/// Akun pengguna / bidang (khusus administrator).
class UserRepository {
  UserRepository(this._api);

  final ApiClient _api;

  Future<UserAccountPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      '/api/v1/pengguna',
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return UserAccountPage.fromJson(json);
  }

  Future<UserAccount> create(Map<String, dynamic> payload) async {
    final json = await _api.post('/api/v1/pengguna', body: payload);
    return UserAccount.fromJson(asMap(json['data']));
  }

  Future<UserAccount> update(int id, Map<String, dynamic> payload) async {
    final json = await _api.put('/api/v1/pengguna/$id', body: payload);
    return UserAccount.fromJson(asMap(json['data']));
  }

  Future<String> remove(int id) async {
    final json = await _api.delete('/api/v1/pengguna/$id');
    return asStringOr(json['message'], 'Pengguna berhasil dihapus.');
  }
}
