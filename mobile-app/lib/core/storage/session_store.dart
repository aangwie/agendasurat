import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

/// Penyimpanan sesi di perangkat (token, alamat server, cache profil).
class SessionStore {
  static const String _tokenKey = 'agenda_surat.token';
  static const String _baseUrlKey = 'agenda_surat.base_url';
  static const String _userKey = 'agenda_surat.user';
  static const String _institutionKey = 'agenda_surat.institution';

  Future<SharedPreferences> get _prefs => SharedPreferences.getInstance();

  Future<String?> readBaseUrl() async {
    final prefs = await _prefs;
    return prefs.getString(_baseUrlKey);
  }

  Future<void> saveBaseUrl(String value) async {
    final prefs = await _prefs;
    await prefs.setString(_baseUrlKey, value);
  }

  Future<String?> readToken() async {
    final prefs = await _prefs;
    return prefs.getString(_tokenKey);
  }

  Future<Map<String, dynamic>?> readUser() async {
    final prefs = await _prefs;
    return _decodeMap(prefs.getString(_userKey));
  }

  Future<Map<String, dynamic>?> readInstitution() async {
    final prefs = await _prefs;
    return _decodeMap(prefs.getString(_institutionKey));
  }

  Future<void> saveSession({
    required String token,
    required Map<String, dynamic> user,
    Map<String, dynamic>? institution,
  }) async {
    final prefs = await _prefs;
    await prefs.setString(_tokenKey, token);
    await prefs.setString(_userKey, jsonEncode(user));

    if (institution != null) {
      await prefs.setString(_institutionKey, jsonEncode(institution));
    }
  }

  Future<void> saveProfile({
    required Map<String, dynamic> user,
    Map<String, dynamic>? institution,
  }) async {
    final prefs = await _prefs;
    await prefs.setString(_userKey, jsonEncode(user));

    if (institution != null) {
      await prefs.setString(_institutionKey, jsonEncode(institution));
    }
  }

  Future<void> clear() async {
    final prefs = await _prefs;
    await prefs.remove(_tokenKey);
    await prefs.remove(_userKey);
    await prefs.remove(_institutionKey);
  }

  Map<String, dynamic>? _decodeMap(String? value) {
    if (value == null || value.isEmpty) {
      return null;
    }

    try {
      final decoded = jsonDecode(value);
      if (decoded is Map<String, dynamic>) {
        return decoded;
      }
    } catch (_) {
      return null;
    }

    return null;
  }
}
