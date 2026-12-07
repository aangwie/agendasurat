import '../core/utils/json_utils.dart';

/// Satu pilihan isian (nilai + label).
class OptionItem {
  const OptionItem({required this.value, required this.label});

  factory OptionItem.fromJson(Map<String, dynamic> json) {
    return OptionItem(
      value: asStringOr(json['value'], ''),
      label: asStringOr(json['label'], ''),
    );
  }

  final String value;
  final String label;
}

/// Pilihan isian formulir dari endpoint `/api/v1/meta`.
class AppMeta {
  const AppMeta({
    required this.sifat,
    required this.jenisPinjaman,
    required this.statusPinjaman,
    required this.ruangan,
    required this.kendaraan,
    required this.opsiLainnya,
    required this.tahunBerjalan,
  });

  factory AppMeta.fromJson(Map<String, dynamic> json) {
    return AppMeta(
      sifat: asMapList(json['sifat']).map(OptionItem.fromJson).toList(),
      jenisPinjaman:
          asMapList(json['jenis_pinjaman']).map(OptionItem.fromJson).toList(),
      statusPinjaman:
          asMapList(json['status_pinjaman']).map(OptionItem.fromJson).toList(),
      ruangan: asStringList(json['ruangan']),
      kendaraan: asStringList(json['kendaraan']),
      opsiLainnya: asStringOr(json['opsi_lainnya'], 'Lainnya'),
      tahunBerjalan: asIntOr(json['tahun_berjalan'], DateTime.now().year),
    );
  }

  static final AppMeta empty = AppMeta(
    sifat: const <OptionItem>[
      OptionItem(value: 'segera', label: 'Segera/Penting'),
      OptionItem(value: 'terbuka', label: 'Terbuka'),
      OptionItem(value: 'rahasia', label: 'Rahasia'),
    ],
    jenisPinjaman: const <OptionItem>[
      OptionItem(value: 'ruangan', label: 'Ruangan'),
      OptionItem(value: 'kendaraan', label: 'Kendaraan'),
      OptionItem(value: 'lainnya', label: 'Lainnya'),
    ],
    statusPinjaman: const <OptionItem>[
      OptionItem(value: 'dipinjam', label: 'Dipinjam'),
      OptionItem(value: 'tersedia', label: 'Tersedia'),
    ],
    ruangan: const <String>['Ki Hajar Dewantara', 'Dewi Sartika', 'Kartini'],
    kendaraan: const <String>[
      'Kijang Inova',
      'Kijang LGX',
      'Toyota Avanza',
      'Pickup',
    ],
    opsiLainnya: 'Lainnya',
    tahunBerjalan: 2026,
  );

  final List<OptionItem> sifat;
  final List<OptionItem> jenisPinjaman;
  final List<OptionItem> statusPinjaman;
  final List<String> ruangan;
  final List<String> kendaraan;
  final String opsiLainnya;
  final int tahunBerjalan;
}
