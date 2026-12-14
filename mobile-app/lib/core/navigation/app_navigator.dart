import 'package:flutter/material.dart';

import '../../models/numbered_letter.dart';
import '../../screens/agenda/agenda_screen.dart';
import '../../screens/letters/letter_number_requests_screen.dart';

/// Navigasi global dari notifikasi ke layar permintaan nomor surat / agenda.
class AppNavigator {
  AppNavigator._();

  static final GlobalKey<NavigatorState> key = GlobalKey<NavigatorState>();

  /// Buka layar agenda dari notifikasi menu Agenda.
  static void openAgenda() {
    final navigator = key.currentState;

    if (navigator == null) {
      return;
    }

    navigator.push(
      MaterialPageRoute<void>(
        builder: (_) => const AgendaScreen(),
      ),
    );
  }

  /// Buka layar permintaan nomor sesuai jenis surat pada muatan notifikasi.
  static void openLetterRequests(String? payload) {
    final navigator = key.currentState;

    if (navigator == null) {
      return;
    }

    final module = payload == LetterModule.task.requestType
        ? LetterModule.task
        : LetterModule.outgoing;

    navigator.push(
      MaterialPageRoute<void>(
        builder: (_) => LetterNumberRequestsScreen(module: module),
      ),
    );
  }
}
