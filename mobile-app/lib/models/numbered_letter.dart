import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Modul arsip surat bernomor yang tersedia di aplikasi.
enum LetterModule {
  outgoing(
    key: 'surat-keluar',
    endpoint: '/api/v1/surat-keluar',
    title: 'Surat Keluar',
    description: 'Arsip surat keluar per bidang',
  ),
  task(
    key: 'surat-tugas',
    endpoint: '/api/v1/surat-tugas',
    title: 'Surat Tugas',
    description: 'Penugasan pegawai dinas',
  ),
  skKadis(
    key: 'sk-kadis',
    endpoint: '/api/v1/sk-kadis',
    title: 'SK Kadis',
    description: 'Surat keputusan kepala dinas',
  );

  const LetterModule({
    required this.key,
    required this.endpoint,
    required this.title,
    required this.description,
  });

  final String key;
  final String endpoint;
  final String title;
  final String description;
}

/// Surat bernomor (keluar / tugas / SK Kadis).
class NumberedLetter {
  const NumberedLetter({
    required this.id,
    required this.module,
    required this.letterNumber,
    required this.subject,
    required this.bidang,
    required this.letterDateLabel,
    required this.monthLabel,
    required this.year,
    required this.canManage,
    this.letterPrefix,
    this.kodeBidang,
    this.code,
    this.subCode,
    this.letterDate,
    this.createdBy,
  });

  factory NumberedLetter.fromJson(Map<String, dynamic> json) {
    return NumberedLetter(
      id: asIntOr(json['id'], 0),
      module: asStringOr(json['module'], ''),
      letterNumber: asStringOr(json['letter_number'], '—'),
      letterPrefix: asString(json['letter_prefix']),
      kodeBidang: asString(json['kode_bidang']),
      code: asString(json['code']),
      subCode: asString(json['sub_code']),
      year: asIntOr(json['year'], DateTime.now().year),
      monthLabel: asStringOr(json['month_label'], '—'),
      subject: asStringOr(json['subject'], '—'),
      bidang: asStringOr(json['bidang'], '—'),
      letterDateLabel: asStringOr(json['letter_date_label'], '—'),
      createdBy: asString(json['created_by']),
      canManage: asBool(json['can_manage']),
    );
  }

  final int id;
  final String module;
  final String letterNumber;
  final String? letterPrefix;
  final String? kodeBidang;
  final String? code;
  final String? subCode;
  final int year;
  final String monthLabel;
  final String subject;
  final String bidang;
  final String letterDateLabel;
  final DateTime? letterDate;
  final String? createdBy;
  final bool canManage;
}

/// Satu halaman daftar surat bernomor.
class NumberedLetterPage {
  const NumberedLetterPage({
    required this.items,
    required this.meta,
    required this.total,
    required this.totalThisYear,
  });

  final List<NumberedLetter> items;
  final PageMeta meta;
  final int total;
  final int totalThisYear;

  factory NumberedLetterPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return NumberedLetterPage(
      items: asMapList(json['data']).map(NumberedLetter.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      total: asIntOr(filters['total'], 0),
      totalThisYear: asIntOr(filters['total_tahun_ini'], 0),
    );
  }
}
