import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Data pegawai (dibaca dari menu Pegawai web).
class Pegawai {
  const Pegawai({
    required this.id,
    required this.nama,
    this.userId,
    this.nip,
    this.jabatan,
    this.nomorHp,
    this.bidang,
    this.bidangLabel,
    this.kodeBidang,
    this.label = '',
  });

  factory Pegawai.fromJson(Map<String, dynamic> json) {
    final nama = asStringOr(json['nama'], '—');

    return Pegawai(
      id: asIntOr(json['id'], 0),
      userId: asInt(json['user_id']),
      nama: nama,
      nip: asString(json['nip']),
      jabatan: asString(json['jabatan']),
      nomorHp: asString(json['nomor_hp']),
      bidang: asString(json['bidang']),
      bidangLabel: asString(json['bidang_label']),
      kodeBidang: asString(json['kode_bidang']),
      label: asStringOr(json['label'], nama),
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
  final String? kodeBidang;
  final String label;

  String get initials => initialsOf(nama);
}

/// Pilihan bidang (akun pengguna) untuk formulir pegawai.
class BidangOption {
  const BidangOption({
    required this.id,
    required this.name,
    required this.label,
    this.alias,
    this.kodeBidang,
  });

  factory BidangOption.fromJson(Map<String, dynamic> json) {
    return BidangOption(
      id: asIntOr(json['id'], 0),
      name: asStringOr(json['name'], '—'),
      alias: asString(json['alias']),
      kodeBidang: asString(json['kode_bidang']),
      label: asStringOr(json['label'], asStringOr(json['name'], '—')),
    );
  }

  final int id;
  final String name;
  final String? alias;
  final String? kodeBidang;
  final String label;
}

/// Satu halaman daftar pegawai.
class PegawaiPage {
  const PegawaiPage({
    required this.items,
    required this.meta,
    required this.total,
    required this.withPhone,
    required this.bidangOptions,
  });

  factory PegawaiPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return PegawaiPage(
      items: asMapList(json['data']).map(Pegawai.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      total: asIntOr(filters['total'], 0),
      withPhone: asIntOr(filters['with_phone'], 0),
      bidangOptions: asMapList(filters['bidang_options'])
          .map(BidangOption.fromJson)
          .toList(),
    );
  }

  final List<Pegawai> items;
  final PageMeta meta;
  final int total;
  final int withPhone;
  final List<BidangOption> bidangOptions;
}

/// Opsi formulir pegawai.
class PegawaiMeta {
  const PegawaiMeta({required this.bidangOptions, required this.total});

  factory PegawaiMeta.fromJson(Map<String, dynamic> json) {
    return PegawaiMeta(
      bidangOptions: asMapList(json['bidang_options'])
          .map(BidangOption.fromJson)
          .toList(),
      total: asIntOr(json['total'], 0),
    );
  }

  static const PegawaiMeta empty = PegawaiMeta(
    bidangOptions: <BidangOption>[],
    total: 0,
  );

  final List<BidangOption> bidangOptions;
  final int total;
}
