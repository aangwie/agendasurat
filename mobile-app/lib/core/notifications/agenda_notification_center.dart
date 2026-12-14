import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../models/agenda_notification.dart';
import '../../repositories/agenda_repository.dart';
import '../state/session_controller.dart';
import 'notification_service.dart';

/// Memantau notifikasi menu Agenda dan mengatur balon pada tab Agenda.
///
/// Semua peran menerima pemberitahuan permintaan peminjaman baru dan tanggapan
/// (disetujui/ditolak) yang relevan: administrator melihat seluruh permintaan
/// serta tanggapan administrator lain, sedangkan akun bidang melihat permintaan
/// dan tanggapan atas permintaannya sendiri. Balon tab menampilkan jumlah yang
/// belum dilihat dan hilang setelah menu Agenda dibuka.
class AgendaNotificationCenter with WidgetsBindingObserver {
  AgendaNotificationCenter({
    required this.session,
    required this.agenda,
    required this.notifications,
    this.interval = const Duration(seconds: 45),
  });

  final SessionController session;
  final AgendaRepository agenda;
  final NotificationService notifications;
  final Duration interval;

  /// Jumlah notifikasi agenda yang belum dilihat (dipakai balon tab).
  final ValueNotifier<int> count = ValueNotifier<int>(0);

  Timer? _timer;
  bool _polling = false;
  bool _observing = false;
  int? _activeUserId;

  /// Mulai/hentikan pemantauan mengikuti status sesi pengguna.
  void syncSession() {
    final userId = session.user?.id;

    if (!session.isSignedIn || userId == null) {
      _stop();
      count.value = 0;

      return;
    }

    if (_activeUserId == userId && _timer != null) {
      return;
    }

    _stop();
    _activeUserId = userId;
    WidgetsBinding.instance.addObserver(this);
    _observing = true;
    _timer = Timer.periodic(interval, (_) => poll());
    unawaited(poll());
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      unawaited(poll());
    }
  }

  void dispose() {
    _stop();
    count.dispose();
  }

  void _stop() {
    _timer?.cancel();
    _timer = null;
    _activeUserId = null;

    if (_observing) {
      WidgetsBinding.instance.removeObserver(this);
      _observing = false;
    }
  }

  /// Periksa notifikasi agenda terbaru dan tampilkan notifikasi lokal.
  Future<void> poll() async {
    if (_polling || !session.isSignedIn) {
      return;
    }

    final user = session.user;

    if (user == null) {
      return;
    }

    _polling = true;

    try {
      final result = await agenda.notifications();
      count.value = result.count;
      await _notifyNew(user.id, result.items);
    } catch (_) {
      // Gangguan jaringan diabaikan; percobaan berikutnya akan mengulang.
    } finally {
      _polling = false;
    }
  }

  /// Tandai notifikasi agenda sudah dilihat lalu hilangkan balon tab.
  Future<void> markSeen() async {
    if (!session.isSignedIn) {
      return;
    }

    try {
      await agenda.markNotificationsSeen();
    } catch (_) {
      return;
    }

    count.value = 0;
  }

  Future<void> _notifyNew(
    int userId,
    List<AgendaNotificationItem> items,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    final key = 'notif_agenda_$userId';
    final raw = prefs.getString(key);

    // Kunci peristiwa, bukan hanya ID agenda: satu agenda dapat berpindah dari
    // "permintaan" menjadi "disetujui/ditolak" dan tetap memicu notifikasi baru.
    final currentKeys = items.map(_eventKey).toSet();

    // Kunjungan pertama: simpan antrean yang ada tanpa membanjiri notifikasi.
    if (raw == null) {
      await prefs.setString(key, jsonEncode(currentKeys.toList()));

      return;
    }

    final seen = _decodeKeyList(raw);

    for (final item in items) {
      if (seen.contains(_eventKey(item))) {
        continue;
      }

      await notifications.show(
        id: 200000 + item.id,
        title: item.title,
        body: item.body,
        payload: 'agenda',
      );
    }

    await prefs.setString(key, jsonEncode(currentKeys.toList()));
  }

  /// Kunci unik satu peristiwa notifikasi (agenda + jenis peristiwa).
  String _eventKey(AgendaNotificationItem item) => '${item.id}:${item.type}';

  Set<String> _decodeKeyList(String raw) {
    try {
      final decoded = jsonDecode(raw);

      if (decoded is List) {
        return decoded.map((item) => item.toString()).toSet();
      }
    } catch (_) {
      // Data lama rusak: anggap belum pernah dilihat.
    }

    return <String>{};
  }
}
