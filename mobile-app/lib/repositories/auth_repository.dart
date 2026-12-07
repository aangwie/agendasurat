import 'dart:io';

import '../core/api/api_client.dart';
import '../models/auth_result.dart';

/// Autentikasi aplikasi (login token, profil, logout).
class AuthRepository {
  AuthRepository(this._api);

  final ApiClient _api;

  Future<AuthResult> login({
    required String email,
    required String password,
  }) async {
    final json = await _api.post(
      '/api/v1/auth/login',
      body: <String, dynamic>{
        'email': email,
        'password': password,
        'device_name': _deviceName(),
      },
    );

    return AuthResult.fromJson(json);
  }

  Future<SessionSnapshot> me() async {
    final json = await _api.get('/api/v1/auth/me');
    return SessionSnapshot.fromJson(json);
  }

  Future<void> logout() async {
    await _api.post('/api/v1/auth/logout');
  }

  String _deviceName() {
    try {
      final name = 'Android ${Platform.operatingSystemVersion}';
      return name.length > 100 ? name.substring(0, 100) : name;
    } catch (_) {
      return 'Aplikasi Android';
    }
  }
}
