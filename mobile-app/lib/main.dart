import 'dart:async';

import 'package:flutter/material.dart';

import 'app.dart';
import 'core/api/api_client.dart';
import 'core/config/app_config.dart';
import 'core/state/app_services.dart';
import 'core/state/session_controller.dart';
import 'repositories/auth_repository.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();

  final apiClient = ApiClient(baseUrl: AppConfig.defaultBaseUrl);
  final authRepository = AuthRepository(apiClient);
  final session = SessionController(
    apiClient: apiClient,
    authRepository: authRepository,
  );
  final services = AppServices(
    apiClient: apiClient,
    session: session,
    auth: authRepository,
  );

  // Pulihkan token & profil tersimpan. Tidak di-await agar SplashScreen tampil
  // lebih dulu ketika jaringan lambat.
  unawaited(session.restore());

  runApp(AgendaSuratApp(services: services));
}
