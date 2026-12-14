import '../core/utils/json_utils.dart';

/// Satu notifikasi menu Agenda untuk aplikasi Android.
class AgendaNotificationItem {
  const AgendaNotificationItem({
    required this.id,
    required this.type,
    required this.title,
    required this.body,
    this.approvalStatus,
  });

  factory AgendaNotificationItem.fromJson(Map<String, dynamic> json) {
    return AgendaNotificationItem(
      id: asIntOr(json['id'], 0),
      type: asStringOr(json['type'], 'request'),
      title: asStringOr(json['title'], 'Notifikasi Agenda'),
      body: asStringOr(json['body'], ''),
      approvalStatus: asString(json['approval_status']),
    );
  }

  final int id;
  final String type;
  final String title;
  final String body;
  final String? approvalStatus;
}

/// Kumpulan notifikasi agenda yang belum dilihat pengguna.
class AgendaNotificationBatch {
  const AgendaNotificationBatch({required this.count, required this.items});

  factory AgendaNotificationBatch.fromJson(Map<String, dynamic> json) {
    return AgendaNotificationBatch(
      count: asIntOr(json['count'], 0),
      items: asMapList(json['items'])
          .map(AgendaNotificationItem.fromJson)
          .toList(),
    );
  }

  final int count;
  final List<AgendaNotificationItem> items;
}
