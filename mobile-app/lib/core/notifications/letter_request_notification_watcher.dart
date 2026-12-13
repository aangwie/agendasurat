import 'dart:async';
import 'dart:convert';

import 'package:flutter/widgets.dart';
import 'package:shared_preferences/shared_preferences.dart';

import '../../models/letter_number_request.dart';
import '../../models/numbered_letter.dart';
import '../state/app_services.dart';
import 'notification_service.dart';

/// Memantau permintaan nomor surat dan menampilkan notifikasi lokal Android.
///
/// Karena aplikasi belum memakai layanan push (FCM), daftar permintaan
/// diperiksa berkala selama aplikasi berjalan dan saat aplikasi kembali aktif.
/// Notifikasi tetap melengkapi notifikasi WhatsApp yang dikirim server.
class LetterRequestNotificationWatcher with WidgetsBindingObserver {
  LetterRequestNotificationWatcher({
    required this.services,
    required this.notifications,
    this.interval = const Duration(seconds: 45),
  });

  final AppServices services;
  final NotificationService notifications;
  final Duration interval;

  final List<LetterModule> _modules = <LetterModule>[
    LetterModule.outgoing,
    LetterModule.task,
  ];

  Timer? _timer;
  bool _polling = false;
  bool _observing = false;
  int? _activeUserId;

  /// Mulai/hentikan pemantauan mengikuti status sesi pengguna.
  void syncSession() {
    final userId = services.session.user?.id;

    if (!services.session.isSignedIn || userId == null) {
      _stop();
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

  /// Periksa permintaan baru (admin) atau nomor yang terbit (bidang).
  Future<void> poll() async {
    if (_polling || !services.session.isSignedIn) {
      return;
    }

    final user = services.session.user;

    if (user == null) {
      return;
    }

    _polling = true;

    try {
      for (final module in _modules) {
        final result = await services.letterRequests.fetch(module);

        if (result.isAdmin) {
          await _checkAdminRequests(user.id, module, result.items);
        } else {
          await _checkOwnerRequests(user.id, module, result.items);
        }
      }
    } catch (_) {
      // Gangguan jaringan diabaikan; percobaan berikutnya akan mengulang.
    } finally {
      _polling = false;
    }
  }

  Future<void> _checkAdminRequests(
    int userId,
    LetterModule module,
    List<LetterNumberRequest> items,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    final key = 'notif_admin_${module.requestType}_$userId';
    final raw = prefs.getString(key);
    final currentIds = items.map((item) => item.id).toSet();

    // Kunjungan pertama: simpan antrean yang ada tanpa membanjiri notifikasi.
    if (raw == null) {
      await prefs.setString(key, jsonEncode(currentIds.toList()));

      return;
    }

    final seen = _decodeIdList(raw);

    for (final item in items) {
      if (seen.contains(item.id)) {
        continue;
      }

      await notifications.show(
        id: 100000 + item.id,
        title: 'Permintaan Nomor ${module.title} Baru',
        body: '${item.bidangName}: ${item.subject} (${item.letterPrefix})',
        payload: module.requestType,
      );
    }

    await prefs.setString(key, jsonEncode(currentIds.toList()));
  }

  Future<void> _checkOwnerRequests(
    int userId,
    LetterModule module,
    List<LetterNumberRequest> items,
  ) async {
    final prefs = await SharedPreferences.getInstance();
    final key = 'notif_owner_${module.requestType}_$userId';
    final raw = prefs.getString(key);
    final currentStatus = <int, String>{
      for (final item in items) item.id: item.status,
    };

    // Kunjungan pertama: simpan status yang ada tanpa notifikasi mundur.
    if (raw == null) {
      await prefs.setString(key, jsonEncode(currentStatus));

      return;
    }

    final previous = _decodeStatusMap(raw);

    for (final item in items) {
      final wasPending = previous[item.id] == 'pending';

      if (wasPending && item.isFulfilled) {
        await notifications.show(
          id: item.id,
          title: 'Nomor ${module.title} Anda Sudah Terbit',
          body: '${item.letterNumber ?? item.letterPrefix} — ${item.subject}',
          payload: module.requestType,
        );
      }
    }

    await prefs.setString(key, jsonEncode(currentStatus));
  }

  Set<int> _decodeIdList(String raw) {
    try {
      final decoded = jsonDecode(raw);

      if (decoded is List) {
        return decoded
            .map((item) => int.tryParse(item.toString()))
            .whereType<int>()
            .toSet();
      }
    } catch (_) {
      // Data lama rusak: anggap belum pernah dilihat.
    }

    return <int>{};
  }

  Map<int, String> _decodeStatusMap(String raw) {
    try {
      final decoded = jsonDecode(raw);

      if (decoded is Map) {
        final result = <int, String>{};

        decoded.forEach((key, value) {
          final id = int.tryParse(key.toString());

          if (id != null) {
            result[id] = value.toString();
          }
        });

        return result;
      }
    } catch (_) {
      // Data lama rusak: anggap belum pernah dilihat.
    }

    return <int, String>{};
  }
}
