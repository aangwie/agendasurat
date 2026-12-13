import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';

import 'core/config/app_config.dart';
import 'core/navigation/app_navigator.dart';
import 'core/state/app_scope.dart';
import 'core/state/app_services.dart';
import 'core/state/session_controller.dart';
import 'core/theme/app_theme.dart';
import 'screens/home_shell.dart';
import 'screens/login_screen.dart';
import 'screens/splash_screen.dart';

/// Akar aplikasi: memilih layar berdasarkan status sesi.
class AgendaSuratApp extends StatelessWidget {
  const AgendaSuratApp({super.key, required this.services});

  final AppServices services;

  @override
  Widget build(BuildContext context) {
    return AppScope(
      services: services,
      child: ListenableBuilder(
        listenable: services.session,
        builder: (context, _) {
          final status = services.session.status;

          return MaterialApp(
            title: AppConfig.appName,
            navigatorKey: AppNavigator.key,
            debugShowCheckedModeBanner: false,
            theme: AppTheme.light(),
            darkTheme: AppTheme.dark(),
            themeMode: ThemeMode.light,
            locale: const Locale('id', 'ID'),
            supportedLocales: const <Locale>[
              Locale('id', 'ID'),
              Locale('en', 'US'),
            ],
            localizationsDelegates: GlobalMaterialLocalizations.delegates,
            home: switch (status) {
              SessionStatus.restoring => const SplashScreen(),
              SessionStatus.signedIn => const HomeShell(),
              SessionStatus.signedOut => const LoginScreen(),
            },
          );
        },
      ),
    );
  }
}
