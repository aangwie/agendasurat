import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Pegawai peserta jadwal kegiatan.
class JadwalPegawai {
  const JadwalPegawai({
    required this.id,
    required this.nama,
    this.userId,
    this.nip,
    this.jabatan,
    this.nomorHp,
    this.bidang,
    this.bidangLabel,
    this.label,
  });

  factory JadwalPegawai.fromJson(Map<String, dynamic> json) {
    return JadwalPegawai(
      id: asIntOr(json['id'], 0),
      userId: asInt(json['user_id']),
      nama: asStringOr(json['nama'], '—'),
      nip: asString(json['nip']),
      jabatan: asString(json['jabatan']),
      nomorHp: asString(json['nomor_hp']),
      bidang: asString(json['bidang']),
      bidangLabel: asString(json['bidang_label']),
      label: asString(json['label']),
    );
  }

  final int id;
  final int? userId;
  final String nama;
  final String? nip;
  final String? jabatan;
  final String? nomorHp;
  final String? bidang;
  final String? bidangLabel;
  final String? label;

  String get pickerLabel => label ?? nama;
}

/// Jadwal kegiatan (dengan notifikasi WhatsApp di server).
class JadwalKegiatan {
  const JadwalKegiatan({
    required this.id,
    required this.acara,
    required this.tanggalLabel,
    required this.jamLabel,
    required this.tempat,
    required this.pegawaiCount,
    this.tanggal,
    this.jam,
    this.pegawaiIds = const <int>[],
    this.pegawai = const <JadwalPegawai>[],
    this.createdBy,
  });

  factory JadwalKegiatan.fromJson(Map<String, dynamic> json) {
    return JadwalKegiatan(
      id: asIntOr(json['id'], 0),
      acara: asStringOr(json['acara'], '—'),
      tanggal: parseTanggal(asString(json['tanggal_kegiatan'])),
      tanggalLabel: asStringOr(json['tanggal_label'], '—'),
      jam: asString(json['jam']),
      jamLabel: asStringOr(json['jam_label'], '—'),
      tempat: asStringOr(json['tempat'], '—'),
      pegawaiCount: asIntOr(json['pegawai_count'], 0),
      pegawaiIds: asList(json['pegawai_ids'])
          .map((item) => asIntOr(item, 0))
          .where((item) => item > 0)
          .toList(),
      pegawai: asMapList(json['pegawai']).map(JadwalPegawai.fromJson).toList(),
      createdBy: asString(json['created_by']),
    );
  }

  final int id;
  final String acara;
  final DateTime? tanggal;
  final String tanggalLabel;
  final String jamLabel;
  final String? jam;
  final String tempat;
  final int pegawaiCount;
  final List<int> pegawaiIds;
  final List<JadwalPegawai> pegawai;
  final String? createdBy;
}

/// Satu halaman daftar jadwal kegiatan.
class JadwalPage {
  const JadwalPage({
    required this.items,
    required this.meta,
    required this.total,
    required this.upcoming,
  });

  final List<JadwalKegiatan> items;
  final PageMeta meta;
  final int total;
  final int upcoming;

  factory JadwalPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return JadwalPage(
      items: asMapList(json['data']).map(JadwalKegiatan.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      total: asIntOr(filters['total'], 0),
      upcoming: asIntOr(filters['upcoming'], 0),
    );
  }
}

/// Opsi formulir jadwal dari `/api/v1/jadwal-kegiatan/meta`.
class JadwalMeta {
  const JadwalMeta({
    required this.pegawais,
    required this.notifyEnabled,
    required this.pendingNotifikasi,
    required this.total,
    required this.upcoming,
  });

  factory JadwalMeta.fromJson(Map<String, dynamic> json) {
    return JadwalMeta(
      pegawais:
          asMapList(json['pegawais']).map(JadwalPegawai.fromJson).toList(),
      notifyEnabled: asBool(json['notify_enabled']),
      pendingNotifikasi: asIntOr(json['pending_notifikasi'], 0),
      total: asIntOr(json['total'], 0),
      upcoming: asIntOr(json['upcoming'], 0),
    );
  }

  static const JadwalMeta empty = JadwalMeta(
    pegawais: <JadwalPegawai>[],
    notifyEnabled: false,
    pendingNotifikasi: 0,
    total: 0,
    upcoming: 0,
  );

  final List<JadwalPegawai> pegawais;
  final bool notifyEnabled;
  final int pendingNotifikasi;
  final int total;
  final int upcoming;
}
