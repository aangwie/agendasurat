import 'dart:convert';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Penyimpanan sesi di perangkat (token, alamat server, cache profil).
///
/// Token disimpan di secure storage (Android Keystore/EncryptedSharedPreferences)
/// agar tidak terbaca sebagai teks biasa. Data non-sensitif tetap memakai
/// SharedPreferences agar mudah dibaca saat aplikasi dimulai.
class SessionStore {
  static const String _tokenKey = 'agenda_surat.token';
  static const String _baseUrlKey = 'agenda_surat.base_url';
  static const String _userKey = 'agenda_surat.user';
  static const String _institutionKey = 'agenda_surat.institution';

  static const FlutterSecureStorage _secureStorage = FlutterSecureStorage();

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
    final token = await _secureStorage.read(key: _tokenKey);
    if (token != null && token.isNotEmpty) {
      return token;
    }

    // Migrasi token lama yang masih tersimpan sebagai teks biasa.
    final prefs = await _prefs;
    final legacyToken = prefs.getString(_tokenKey);
    if (legacyToken == null || legacyToken.isEmpty) {
      return null;
    }

    await _secureStorage.write(key: _tokenKey, value: legacyToken);
    await prefs.remove(_tokenKey);

    return legacyToken;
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
    await _secureStorage.write(key: _tokenKey, value: token);

    final prefs = await _prefs;
    await prefs.remove(_tokenKey);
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
    await _secureStorage.delete(key: _tokenKey);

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
