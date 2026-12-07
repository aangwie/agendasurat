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
    );
  }

  final bool available;
  final String kind;
  final String? name;
  final String? mime;
  final String? url;
}

/// Satu baris disposisi surat masuk.
class Disposition {
  const Disposition({
    required this.id,
    required this.kodeBidang,
    required this.bidangName,
    required this.status,
    required this.statusLabel,
    this.sentAtLabel,
  });

  factory Disposition.fromJson(Map<String, dynamic> json) {
    return Disposition(
      id: asIntOr(json['id'], 0),
      kodeBidang: asStringOr(json['kode_bidang'], '—'),
      bidangName: asStringOr(json['bidang_name'], '—'),
      status: asStringOr(json['status'], ''),
      statusLabel: asStringOr(json['status_label'], '—'),
      sentAtLabel: asString(json['sent_at_label']),
    );
  }

  final int id;
  final String kodeBidang;
  final String bidangName;
  final String status;
  final String statusLabel;
  final String? sentAtLabel;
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
      hasAttachment: asBool(json['has_attachment']),
      attachment: AttachmentInfo.fromJson(asMap(json['attachment'])),
      canManage: asBool(json['can_manage']),
      dispositions: asMapList(json['dispositions'])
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
  final bool hasAttachment;
  final AttachmentInfo attachment;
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
