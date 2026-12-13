import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';

/// Permintaan nomor surat keluar / surat tugas dari akun bidang.
class LetterNumberRequest {
  const LetterNumberRequest({
    required this.id,
    required this.userId,
    required this.letterType,
    required this.letterPrefix,
    required this.subject,
    required this.letterDateLabel,
    required this.bidangName,
    required this.status,
    required this.statusLabel,
    required this.requestedAtLabel,
    this.letterDate,
    this.kodeBidang,
    this.letterNumber,
    this.attachmentName,
    this.attachmentKind,
    this.attachmentUrl,
  });

  factory LetterNumberRequest.fromJson(Map<String, dynamic> json) {
    return LetterNumberRequest(
      id: asIntOr(json['id'], 0),
      userId: asIntOr(json['user_id'], 0),
      letterType: asStringOr(json['letter_type'], 'outgoing'),
      letterPrefix: asStringOr(json['letter_prefix'], '—'),
      subject: asStringOr(json['subject'], '—'),
      letterDate: parseTanggal(asString(json['letter_date'])),
      letterDateLabel: asStringOr(json['letter_date_label'], '—'),
      kodeBidang: asString(json['kode_bidang']),
      bidangName: asStringOr(json['bidang_name'], '—'),
      status: asStringOr(json['status'], 'pending'),
      statusLabel: asStringOr(json['status_label'], 'Menunggu nomor'),
      requestedAtLabel: asStringOr(json['requested_at_label'], '—'),
      letterNumber: asString(json['letter_number']),
      attachmentName: asString(json['attachment_name']),
      attachmentKind: asString(json['attachment_kind']),
      attachmentUrl: asString(json['attachment_url']),
    );
  }

  final int id;
  final int userId;
  final String letterType;
  final String letterPrefix;
  final String subject;
  final DateTime? letterDate;
  final String letterDateLabel;
  final String? kodeBidang;
  final String bidangName;
  final String status;
  final String statusLabel;
  final String requestedAtLabel;
  final String? letterNumber;
  final String? attachmentName;
  final String? attachmentKind;
  final String? attachmentUrl;

  bool get hasAttachment =>
      attachmentName != null && attachmentName!.trim().isNotEmpty;

  bool get isPending => status == 'pending';

  bool get isFulfilled => status == 'fulfilled';
}

/// Daftar permintaan nomor surat beserta jumlah yang masih menunggu.
class LetterNumberRequestList {
  const LetterNumberRequestList({
    required this.items,
    required this.pendingCount,
    required this.isAdmin,
  });

  factory LetterNumberRequestList.fromJson(Map<String, dynamic> json) {
    return LetterNumberRequestList(
      items: asMapList(json['data'])
          .map(LetterNumberRequest.fromJson)
          .toList(),
      pendingCount: asIntOr(json['pending_count'], 0),
      isAdmin: asBool(json['is_admin']),
    );
  }

  final List<LetterNumberRequest> items;
  final int pendingCount;
  final bool isAdmin;

  static const LetterNumberRequestList empty = LetterNumberRequestList(
    items: <LetterNumberRequest>[],
    pendingCount: 0,
    isAdmin: false,
  );
}
