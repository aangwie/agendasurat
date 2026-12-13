import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

/// Notifikasi lokal Android untuk permintaan nomor surat.
///
/// Dipakai bersama notifikasi WhatsApp: administrator menerima pemberitahuan
/// saat ada permintaan baru, sedangkan akun bidang menerima pemberitahuan saat
/// nomor suratnya terbit.
class NotificationService {
  NotificationService();

  final FlutterLocalNotificationsPlugin _plugin =
      FlutterLocalNotificationsPlugin();

  bool _ready = false;

  /// Dipanggil saat pengguna mengetuk notifikasi (payload = jenis surat).
  void Function(String? payload)? onSelected;

  bool get isReady => _ready;

  Future<void> init() async {
    const settings = InitializationSettings(
      android: AndroidInitializationSettings('@mipmap/ic_launcher'),
    );

    try {
      await _plugin.initialize(
        settings: settings,
        onDidReceiveNotificationResponse: (response) {
          onSelected?.call(response.payload);
        },
      );

      final android = _plugin.resolvePlatformSpecificImplementation<
          AndroidFlutterLocalNotificationsPlugin>();

      // Android 13+ meminta izin notifikasi sekali saat pertama dibuka.
      await android?.requestNotificationsPermission();

      _ready = true;
    } catch (error) {
      // Notifikasi tidak boleh menghalangi aplikasi untuk dibuka.
      debugPrint('Notifikasi lokal tidak dapat diinisialisasi: $error');
    }
  }

  Future<void> show({
    required int id,
    required String title,
    required String body,
    String? payload,
  }) async {
    if (!_ready) {
      return;
    }

    const details = NotificationDetails(
      android: AndroidNotificationDetails(
        'permintaan_nomor_surat',
        'Permintaan Nomor Surat',
        channelDescription:
            'Pemberitahuan permintaan nomor surat baru dan nomor yang terbit.',
        importance: Importance.high,
        priority: Priority.high,
      ),
    );

    try {
      await _plugin.show(
        id: id,
        title: title,
        body: body,
        notificationDetails: details,
        payload: payload,
      );
    } catch (error) {
      debugPrint('Gagal menampilkan notifikasi lokal: $error');
    }
  }
}
