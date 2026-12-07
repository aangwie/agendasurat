import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../api/api_exception.dart';
import '../../models/auth_result.dart';
import '../../models/institution.dart';
import '../../models/user.dart';
import '../../repositories/auth_repository.dart';
import '../storage/session_store.dart';

enum SessionStatus { restoring, signedOut, signedIn }

/// Status sesi aplikasi: token, profil, dan alamat server aktif.
class SessionController extends ChangeNotifier {
  SessionController({
    required this.apiClient,
    required AuthRepository authRepository,
    SessionStore? store,
  })  : _authRepository = authRepository,
        _store = store ?? SessionStore();

  final ApiClient apiClient;
  final AuthRepository _authRepository;
  final SessionStore _store;

  SessionStatus status = SessionStatus.restoring;
  User? user;
  Institution? institution;

  bool get isSignedIn => status == SessionStatus.signedIn;

  bool get isRestoring => status == SessionStatus.restoring;

  String get baseUrl => apiClient.baseUrl;

  /// Muat sesi tersimpan lalu segarkan profil dari server di latar belakang.
  Future<void> restore() async {
    status = SessionStatus.restoring;

    final savedUrl = await _store.readBaseUrl();
    if (savedUrl != null && savedUrl.isNotEmpty) {
      apiClient.baseUrl = savedUrl;
    }

    final token = await _store.readToken();
    if (token == null || token.isEmpty) {
      status = SessionStatus.signedOut;
      notifyListeners();
      return;
    }

    apiClient.token = token;

    final cachedUser = await _store.readUser();
    final cachedInstitution = await _store.readInstitution();

    // Profil tersimpan: aplikasi dapat langsung dibuka walau jaringan lambat.
    if (cachedUser != null) {
      user = User.fromJson(cachedUser);
      institution = cachedInstitution != null
          ? Institution.fromJson(cachedInstitution)
          : null;
      status = SessionStatus.signedIn;
      notifyListeners();

      await _refreshSilently();
      return;
    }

    try {
      final snapshot = await _authRepository.me();
      user = snapshot.user;
      institution = snapshot.institution;
      await _store.saveProfile(
        user: user!.toJson(),
        institution: institution?.toJson(),
      );
      status = SessionStatus.signedIn;
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await _clearLocalSession();
      }
      status = SessionStatus.signedOut;
    }

    notifyListeners();
  }

  /// Segarkan profil tanpa mengganggu tampilan; galat jaringan diabaikan
  /// karena data cache masih dapat dipakai.
  Future<void> _refreshSilently() async {
    try {
      final snapshot = await _authRepository.me();
      user = snapshot.user;
      institution = snapshot.institution ?? institution;
      await _store.saveProfile(
        user: user!.toJson(),
        institution: institution?.toJson(),
      );
      notifyListeners();
    } on ApiException catch (error) {
      if (error.isUnauthorized) {
        await _clearLocalSession();
        status = SessionStatus.signedOut;
        notifyListeners();
      }
    }
  }

  /// Masuk dan simpan token pada perangkat.
  Future<void> login({
    required String email,
    required String password,
    required String serverUrl,
  }) async {
    apiClient.baseUrl = serverUrl;

    final result = await _authRepository.login(
      email: email,
      password: password,
    );

    apiClient.token = result.token;
    user = result.user;
    institution = result.institution;

    await _store.saveBaseUrl(apiClient.baseUrl);
    await _store.saveSession(
      token: result.token,
      user: result.user.toJson(),
      institution: result.institution?.toJson(),
    );

    status = SessionStatus.signedIn;
    notifyListeners();
  }

  /// Keluar dari akun dan hapus token di server.
  Future<void> logout() async {
    try {
      await _authRepository.logout();
    } catch (_) {
      // Token mungkin sudah kedaluwarsa; sesi lokal tetap dibersihkan.
    }

    await _clearLocalSession();
    status = SessionStatus.signedOut;
    notifyListeners();
  }

  /// Dipanggil ketika server menolak token (401).
  Future<void> handleUnauthorized() async {
    await _clearLocalSession();
    status = SessionStatus.signedOut;
    notifyListeners();
  }

  /// Segarkan profil dari server (dipakai halaman profil).
  Future<void> refreshProfile() async {
    final snapshot = await _authRepository.me();
    user = snapshot.user;
    institution = snapshot.institution ?? institution;
    await _store.saveProfile(
      user: user!.toJson(),
      institution: institution?.toJson(),
    );
    notifyListeners();
  }

  Future<void> _clearLocalSession() async {
    apiClient.token = null;
    user = null;
    institution = null;
    await _store.clear();
  }
}
