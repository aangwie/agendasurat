import 'package:flutter/foundation.dart';

import '../api/api_client.dart';
import '../storage/session_store.dart';
import '../../models/app_version.dart';
import '../../repositories/app_version_repository.dart';

enum AppVersionStatus { checking, upToDate, updateRequired, error }

/// Memeriksa versi aplikasi ke server sebelum pengguna melakukan tindakan apa pun.
class AppVersionController extends ChangeNotifier {
  AppVersionController({
    required this.apiClient,
    SessionStore? store,
  }) : _store = store ?? SessionStore();

  final ApiClient apiClient;
  final SessionStore _store;

  late final AppVersionRepository _repository = AppVersionRepository(apiClient);

  AppVersionStatus status = AppVersionStatus.checking;
  AppVersionInfo? info;
  String? error;

  bool _checking = false;

  /// Periksa versi terbaru. Selama versi lama, aplikasi terkunci di layar update.
  Future<void> check() async {
    if (_checking) {
      return;
    }

    _checking = true;
    status = AppVersionStatus.checking;
    error = null;
    notifyListeners();

    try {
      final savedUrl = await _store.readBaseUrl();
      if (savedUrl != null && savedUrl.isNotEmpty) {
        apiClient.baseUrl = savedUrl;
      }

      final result = await _repository.fetch();
      info = result;
      status = result.requiresUpdate
          ? AppVersionStatus.updateRequired
          : AppVersionStatus.upToDate;
    } catch (exception) {
      error = exception.toString();
      status = AppVersionStatus.error;
    } finally {
      _checking = false;
      notifyListeners();
    }
  }
}
