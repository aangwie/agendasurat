import '../core/utils/formatters.dart';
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

  /// Jenis permintaan nomor surat pada API (`outgoing` / `task`).
  String get requestType =>
      this == LetterModule.task ? 'task' : 'outgoing';

  /// SK Kadis tidak memiliki alur permintaan nomor dari bidang.
  bool get supportsNumberRequests => this != LetterModule.skKadis;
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
    required this.month,
    required this.canManage,
    this.letterPrefix,
    this.kodeBidang,
    this.code,
    this.subCode,
    this.letterDate,
    this.createdBy,
  });

  factory NumberedLetter.fromJson(Map<String, dynamic> json) {
    final month = asIntOr(json['month'], 1);

    return NumberedLetter(
      id: asIntOr(json['id'], 0),
      module: asStringOr(json['module'], ''),
      letterNumber: asStringOr(json['letter_number'], '—'),
      letterPrefix: asString(json['letter_prefix']),
      kodeBidang: asString(json['kode_bidang']),
      code: asString(json['code']),
      subCode: asString(json['sub_code']),
      year: asIntOr(json['year'], DateTime.now().year),
      month: month,
      monthLabel: asStringOr(
        json['month_label'],
        formatBulanPanjang(month),
      ),
      subject: asStringOr(json['subject'], '—'),
      bidang: asStringOr(json['bidang'], '—'),
      letterDate: parseTanggal(asString(json['letter_date'])),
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
  final int month;
  final String monthLabel;
  final String subject;
  final String bidang;
  final DateTime? letterDate;
  final String letterDateLabel;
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

/// Satu pilihan bulan pada formulir surat bernomor.
class NumberedMonthOption {
  const NumberedMonthOption({required this.value, required this.label});

  factory NumberedMonthOption.fromJson(Map<String, dynamic> json) {
    return NumberedMonthOption(
      value: asIntOr(json['value'], 1),
      label: asStringOr(json['label'], '—'),
    );
  }

  final int value;
  final String label;
}

/// Akun bidang yang dapat dipilih administrator sebagai pemilik surat.
class BidangUserOption {
  const BidangUserOption({
    required this.id,
    required this.name,
    required this.label,
    this.alias,
    this.kodeBidang,
  });

  factory BidangUserOption.fromJson(Map<String, dynamic> json) {
    return BidangUserOption(
      id: asIntOr(json['id'], 0),
      name: asStringOr(json['name'], '—'),
      alias: asString(json['alias']),
      label: asStringOr(json['label'], asStringOr(json['name'], '—')),
      kodeBidang: asString(json['kode_bidang']),
    );
  }

  final int id;
  final String name;
  final String? alias;
  final String label;
  final String? kodeBidang;
}

/// Nilai awal formulir surat bernomor.
class NumberedLetterDefaults {
  const NumberedLetterDefaults({
    required this.year,
    required this.month,
    required this.code,
    required this.subCode,
    required this.letterPrefix,
    this.bidangUserId,
  });

  factory NumberedLetterDefaults.fromJson(Map<String, dynamic> json) {
    return NumberedLetterDefaults(
      year: asIntOr(json['year'], DateTime.now().year),
      month: asIntOr(json['month'], DateTime.now().month),
      code: asStringOr(json['code'], '00'),
      subCode: asStringOr(json['sub_code'], '01'),
      letterPrefix: asStringOr(json['letter_prefix'], ''),
      bidangUserId: asInt(json['bidang_user_id']),
    );
  }

  final int year;
  final int month;
  final String code;
  final String subCode;
  final String letterPrefix;
  final int? bidangUserId;
}

/// Opsi & izin formulir surat bernomor dari `/api/v1/.../meta`.
class NumberedLetterMeta {
  const NumberedLetterMeta({
    required this.years,
    required this.months,
    required this.codes,
    required this.subCodes,
    required this.monthCodes,
    required this.bidangUsers,
    required this.canManage,
    required this.canSelectBidang,
    required this.defaults,
    required this.total,
    required this.totalThisYear,
    this.currentUserBidang,
    this.currentUserKodeBidang,
  });

  factory NumberedLetterMeta.fromJson(Map<String, dynamic> json) {
    final currentUser = asMap(json['current_user']);
    final monthCodes = <int, List<String>>{};

    asMap(json['month_codes']).forEach((key, value) {
      final month = int.tryParse(key);
      if (month != null) {
        monthCodes[month] = asStringList(value);
      }
    });

    return NumberedLetterMeta(
      years: asList(json['years'])
          .map((item) => asIntOr(item, 0))
          .where((item) => item > 0)
          .toList(),
      months: asMapList(json['months'])
          .map(NumberedMonthOption.fromJson)
          .toList(),
      codes: asStringList(json['codes']),
      subCodes: asStringList(json['sub_codes']),
      monthCodes: monthCodes,
      bidangUsers: asMapList(json['bidang_users'])
          .map(BidangUserOption.fromJson)
          .toList(),
      canManage: asBool(json['can_manage']),
      canSelectBidang: asBool(json['can_select_bidang']),
      currentUserBidang: asString(currentUser['bidang_label']),
      currentUserKodeBidang: asString(currentUser['kode_bidang']),
      defaults: NumberedLetterDefaults.fromJson(asMap(json['defaults'])),
      total: asIntOr(json['total'], 0),
      totalThisYear: asIntOr(json['total_tahun_ini'], 0),
    );
  }

  static NumberedLetterMeta empty() {
    final now = DateTime.now();
    final month = now.month;
    final start = (month - 1) * 5;
    final codes = List<String>.generate(
      5,
      (index) => (start + index).toString().padLeft(2, '0'),
    );

    return NumberedLetterMeta(
      years: <int>[now.year, now.year - 1, now.year + 1],
      months: List<NumberedMonthOption>.generate(
        12,
        (index) => NumberedMonthOption(
          value: index + 1,
          label: formatBulanPanjang(index + 1),
        ),
      ),
      codes: List<String>.generate(
        60,
        (index) => index.toString().padLeft(2, '0'),
      ),
      subCodes: List<String>.generate(
        99,
        (index) => (index + 1).toString().padLeft(2, '0'),
      ),
      monthCodes: <int, List<String>>{
        for (var index = 1; index <= 12; index++)
          index: List<String>.generate(
            5,
            (offset) =>
                ((index - 1) * 5 + offset).toString().padLeft(2, '0'),
          ),
      },
      bidangUsers: const <BidangUserOption>[],
      canManage: true,
      canSelectBidang: false,
      defaults: NumberedLetterDefaults(
        year: now.year,
        month: month,
        code: codes.first,
        subCode: '01',
        letterPrefix: '',
      ),
      total: 0,
      totalThisYear: 0,
    );
  }

  final List<int> years;
  final List<NumberedMonthOption> months;
  final List<String> codes;
  final List<String> subCodes;
  final Map<int, List<String>> monthCodes;
  final List<BidangUserOption> bidangUsers;
  final bool canManage;
  final bool canSelectBidang;
  final String? currentUserBidang;
  final String? currentUserKodeBidang;
  final NumberedLetterDefaults defaults;
  final int total;
  final int totalThisYear;

  List<String> codesForMonth(int month) => monthCodes[month] ?? codes;

  String get defaultBidangLabel {
    if (currentUserBidang != null) {
      return currentUserBidang!;
    }
    return 'Bidang akun';
  }
}
