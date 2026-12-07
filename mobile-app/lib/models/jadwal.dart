import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Pegawai peserta jadwal kegiatan.
class JadwalPegawai {
  const JadwalPegawai({
    required this.id,
    required this.nama,
    this.nip,
    this.jabatan,
    this.bidang,
  });

  factory JadwalPegawai.fromJson(Map<String, dynamic> json) {
    return JadwalPegawai(
      id: asIntOr(json['id'], 0),
      nama: asStringOr(json['nama'], '—'),
      nip: asString(json['nip']),
      jabatan: asString(json['jabatan']),
      bidang: asString(json['bidang']),
    );
  }

  final int id;
  final String nama;
  final String? nip;
  final String? jabatan;
  final String? bidang;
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
    this.pegawai = const <JadwalPegawai>[],
    this.createdBy,
  });

  factory JadwalKegiatan.fromJson(Map<String, dynamic> json) {
    return JadwalKegiatan(
      id: asIntOr(json['id'], 0),
      acara: asStringOr(json['acara'], '—'),
      tanggal: parseTanggal(asString(json['tanggal_kegiatan'])),
      tanggalLabel: asStringOr(json['tanggal_label'], '—'),
      jamLabel: asStringOr(json['jam_label'], '—'),
      tempat: asStringOr(json['tempat'], '—'),
      pegawaiCount: asIntOr(json['pegawai_count'], 0),
      pegawai: asMapList(json['pegawai']).map(JadwalPegawai.fromJson).toList(),
      createdBy: asString(json['created_by']),
    );
  }

  final int id;
  final String acara;
  final DateTime? tanggal;
  final String tanggalLabel;
  final String jamLabel;
  final String tempat;
  final int pegawaiCount;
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
