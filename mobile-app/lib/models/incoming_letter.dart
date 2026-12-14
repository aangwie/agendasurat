import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Lampiran surat masuk (tautan unduh bertanda tangan dari server).
class AttachmentInfo {
  const AttachmentInfo({
    required this.available,
    required this.kind,
    this.name,
    this.mime,
    this.url,
    this.sizeKb,
    this.maxKb,
  });

  factory AttachmentInfo.fromJson(Map<String, dynamic>? json) {
    if (json == null || json.isEmpty) {
      return const AttachmentInfo(available: false, kind: 'other');
    }

    return AttachmentInfo(
      available: asBool(json['available']),
      kind: asStringOr(json['kind'], 'other'),
      name: asString(json['name']),
      mime: asString(json['mime']),
      url: asString(json['url']),
      sizeKb: asInt(json['size_kb']),
      maxKb: asInt(json['max_kb']),
    );
  }

  final bool available;
  final String kind;
  final String? name;
  final String? mime;
  final String? url;
  final int? sizeKb;
  final int? maxKb;

  bool get isImage => kind == 'image';
}

/// Satu baris disposisi surat masuk.
class Disposition {
  const Disposition({
    required this.id,
    required this.kodeBidang,
    required this.bidangName,
    required this.status,
    required this.statusLabel,
    this.alias,
    this.label,
    this.sentAtLabel,
  });

  factory Disposition.fromJson(Map<String, dynamic> json) {
    return Disposition(
      id: asIntOr(json['id'], 0),
      kodeBidang: asStringOr(json['kode_bidang'], '—'),
      bidangName: asStringOr(json['bidang_name'], '—'),
      alias: asString(json['alias']),
      label: asString(json['label']),
      status: asStringOr(json['status'], ''),
      statusLabel: asStringOr(json['status_label'], '—'),
      sentAtLabel: asString(json['sent_at_label']),
    );
  }

  final int id;
  final String kodeBidang;
  final String bidangName;
  final String? alias;
  final String? label;
  final String status;
  final String statusLabel;
  final String? sentAtLabel;

  /// Label pendek yang ditampilkan: alias bidang (mis. SD, SMP, PAUD, PTK),
  /// atau nama bidang lengkap bila alias belum diisi.
  String get displayLabel {
    final short = (alias ?? '').trim();
    if (short.isNotEmpty) {
      return short;
    }
    final full = (label ?? '').trim();
    if (full.isNotEmpty) {
      return full;
    }
    return bidangName;
  }
}

/// Surat masuk.
class IncomingLetter {
  const IncomingLetter({
    required this.id,
    required this.agendaNumber,
    required this.year,
    required this.receivedDateLabel,
    required this.letterDateLabel,
    required this.letterNumber,
    required this.sender,
    required this.subject,
    required this.sifatLabels,
    required this.hasAttachment,
    required this.attachment,
    required this.canManage,
    this.sifatValues = const <String>[],
    this.printUrl,
    this.receivedDate,
    this.letterDate,
    this.dispositions = const <Disposition>[],
    this.createdAtLabel,
    this.updatedAtLabel,
  });

  factory IncomingLetter.fromJson(Map<String, dynamic> json) {
    return IncomingLetter(
      id: asIntOr(json['id'], 0),
      agendaNumber: asStringOr(json['agenda_number'], '—'),
      year: asIntOr(json['year'], DateTime.now().year),
      receivedDate: parseTanggal(asString(json['received_date'])),
      receivedDateLabel: asStringOr(json['received_date_label'], '—'),
      letterDate: parseTanggal(asString(json['letter_date'])),
      letterDateLabel: asStringOr(json['letter_date_label'], '—'),
      letterNumber: asStringOr(json['letter_number'], '—'),
      sender: asStringOr(json['sender'], '—'),
      subject: asStringOr(json['subject'], '—'),
      sifatLabels: asStringList(json['sifat_labels']),
      sifatValues: asStringList(json['sifat']),
      hasAttachment: asBool(json['has_attachment']),
      attachment: AttachmentInfo.fromJson(asMap(json['attachment'])),
      printUrl: asString(json['print_url']),
      canManage: asBool(json['can_manage']),
      dispositions: asMapList(json['disposition_targets']).isNotEmpty
          ? asMapList(json['disposition_targets'])
              .map(Disposition.fromJson)
              .toList()
          : asMapList(json['dispositions'])
              .map(Disposition.fromJson)
              .toList(),
      createdAtLabel: asString(json['created_at_label']),
      updatedAtLabel: asString(json['updated_at_label']),
    );
  }

  final int id;
  final String agendaNumber;
  final int year;
  final DateTime? receivedDate;
  final String receivedDateLabel;
  final DateTime? letterDate;
  final String letterDateLabel;
  final String letterNumber;
  final String sender;
  final String subject;
  final List<String> sifatLabels;
  final List<String> sifatValues;
  final bool hasAttachment;
  final AttachmentInfo attachment;
  final String? printUrl;
  final bool canManage;
  final List<Disposition> dispositions;
  final String? createdAtLabel;
  final String? updatedAtLabel;

  bool get hasDispositions => dispositions.isNotEmpty;
}

/// Filter yang dikirim balik server pada daftar surat masuk.
class IncomingFilters {
  const IncomingFilters({
    required this.q,
    required this.year,
    required this.years,
    required this.canManage,
    required this.suggestedAgendaNumber,
    required this.totalYear,
  });

  factory IncomingFilters.fromJson(Map<String, dynamic>? json) {
    if (json == null || json.isEmpty) {
      return empty;
    }

    return IncomingFilters(
      q: asStringOr(json['q'], ''),
      year: asIntOr(json['tahun'], DateTime.now().year),
      years: asList(json['years'])
          .map((item) => asIntOr(item, 0))
          .where((item) => item > 0)
          .toList(),
      canManage: asBool(json['can_manage']),
      suggestedAgendaNumber: asStringOr(json['suggested_agenda_number'], '0'),
      totalYear: asIntOr(json['total_year'], 0),
    );
  }

  static final IncomingFilters empty = IncomingFilters(
    q: '',
    year: DateTime.now().year,
    years: <int>[DateTime.now().year],
    canManage: false,
    suggestedAgendaNumber: '0',
    totalYear: 0,
  );

  final String q;
  final int year;
  final List<int> years;
  final bool canManage;
  final String suggestedAgendaNumber;
  final int totalYear;
}

/// Satu halaman daftar surat masuk.
class IncomingLetterPage {
  const IncomingLetterPage({
    required this.items,
    required this.meta,
    required this.filters,
  });

  final List<IncomingLetter> items;
  final PageMeta meta;
  final IncomingFilters filters;
}

/// Tujuan disposisi (bidang penerima) pada popup disposisi.
class DispositionTarget {
  const DispositionTarget({
    required this.kodeBidang,
    required this.name,
    required this.label,
    required this.canReceive,
    this.alias,
    this.dispositionId,
    this.lastStatus,
    this.lastStatusLabel,
    this.lastSentAt,
  });

  factory DispositionTarget.fromJson(Map<String, dynamic> json) {
    return DispositionTarget(
      kodeBidang: asStringOr(json['kode_bidang'], '—'),
      name: asStringOr(json['name'], '—'),
      alias: asString(json['alias']),
      label: asStringOr(json['label'], asStringOr(json['name'], '—')),
      canReceive: asBool(json['can_receive']),
      dispositionId: asInt(json['disposition_id']),
      lastStatus: asString(json['last_status']),
      lastStatusLabel: asString(json['last_status_label']),
      lastSentAt: asString(json['last_sent_at']),
    );
  }

  final String kodeBidang;
  final String name;
  final String? alias;
  final String label;
  final bool canReceive;
  final int? dispositionId;
  final String? lastStatus;
  final String? lastStatusLabel;
  final String? lastSentAt;

  bool get hasActiveDisposition =>
      dispositionId != null &&
      (lastStatus == 'sent' ||
          lastStatus == 'pending' ||
          lastStatus == 'failed');
}

/// Data popup disposisi satu surat masuk.
class DispositionData {
  const DispositionData({
    required this.attachment,
    required this.targets,
    this.letterAgendaNumber,
    this.letterNumber,
    this.letterSubject,
    this.letterSender,
    this.letterDateLabel,
    this.receivedDateLabel,
    this.sifatLabels = const <String>[],
  });

  factory DispositionData.fromJson(Map<String, dynamic> json) {
    final letter = asMap(json['letter']);

    return DispositionData(
      attachment: AttachmentInfo.fromJson(asMap(json['attachment'])),
      targets: asMapList(json['bidangs'])
          .map(DispositionTarget.fromJson)
          .toList(),
      letterAgendaNumber: asString(letter['agenda_number']),
      letterNumber: asString(letter['letter_number']),
      letterSubject: asString(letter['subject']),
      letterSender: asString(letter['sender']),
      letterDateLabel: asString(letter['letter_date']),
      receivedDateLabel: asString(letter['received_date']),
      sifatLabels: asStringList(letter['sifat']),
    );
  }

  final AttachmentInfo attachment;
  final List<DispositionTarget> targets;
  final String? letterAgendaNumber;
  final String? letterNumber;
  final String? letterSubject;
  final String? letterSender;
  final String? letterDateLabel;
  final String? receivedDateLabel;
  final List<String> sifatLabels;
}

/// Hasil pengiriman disposisi.
class DispositionResult {
  const DispositionResult({
    required this.ok,
    required this.sent,
    required this.failed,
    required this.skipped,
    required this.message,
    required this.attachment,
  });

  factory DispositionResult.fromJson(Map<String, dynamic> json) {
    return DispositionResult(
      ok: asBool(json['ok']),
      sent: asIntOr(json['sent'], 0),
      failed: asIntOr(json['failed'], 0),
      skipped: asIntOr(json['skipped'], 0),
      message: asStringOr(json['message'], 'Disposisi diproses.'),
      attachment: AttachmentInfo.fromJson(asMap(json['attachment'])),
    );
  }

  final bool ok;
  final int sent;
  final int failed;
  final int skipped;
  final String message;
  final AttachmentInfo attachment;
}
