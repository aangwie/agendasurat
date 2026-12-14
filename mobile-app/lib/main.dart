import 'dart:async';

import 'package:flutter/material.dart';

import 'app.dart';
import 'core/api/api_client.dart';
import 'core/config/app_config.dart';
import 'core/navigation/app_navigator.dart';
import 'core/notifications/letter_request_notification_watcher.dart';
import 'core/notifications/notification_service.dart';
import 'core/state/app_services.dart';
import 'core/state/app_version_controller.dart';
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

  // Notifikasi lokal Android (pelengkap notifikasi WhatsApp dari server).
  final notifications = NotificationService();
  await notifications.init();

  final version = AppVersionController(apiClient: apiClient);

  final services = AppServices(
    apiClient: apiClient,
    session: session,
    auth: authRepository,
    notifications: notifications,
    version: version,
  );

  notifications.onSelected = (payload) {
    if (!session.isSignedIn) {
      return;
    }

    if (payload == 'agenda') {
      services.agendaNotifications.markSeen();
      AppNavigator.openAgenda();

      return;
    }

    AppNavigator.openLetterRequests(payload);
  };

  final notificationWatcher = LetterRequestNotificationWatcher(
    services: services,
    notifications: notifications,
  );
  session.addListener(notificationWatcher.syncSession);
  session.addListener(services.agendaNotifications.syncSession);

  // Pulihkan token & profil tersimpan. Tidak di-await agar SplashScreen tampil
  // lebih dulu ketika jaringan lambat.
  unawaited(session.restore());

  // Wajib memeriksa versi lebih dulu sebelum pengguna dapat melakukan tindakan.
  unawaited(version.check());

  runApp(AgendaSuratApp(services: services));
}
