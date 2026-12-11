import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Satu baris hierarki Kode Wilayah Kearsipan.
class KodeWilayahRow {
  const KodeWilayahRow({
    required this.code,
    required this.name,
    required this.level,
    required this.levelLabel,
    required this.levelShortLabel,
    required this.matched,
    this.parent,
  });

  factory KodeWilayahRow.fromJson(Map<String, dynamic> json) {
    return KodeWilayahRow(
      code: asStringOr(json['code'], '—'),
      name: asStringOr(json['name'], '—'),
      level: asIntOr(json['level'], 1),
      levelLabel: asStringOr(json['level_label'], 'Kode Wilayah'),
      levelShortLabel: asStringOr(json['level_short_label'], 'Kode'),
      parent: asString(json['parent']),
      matched: asBool(json['matched'], fallback: true),
    );
  }

  final String code;
  final String name;
  final int level;
  final String levelLabel;
  final String levelShortLabel;
  final String? parent;
  final bool matched;

  /// Indentasi tampilan sesuai kedalaman hierarki.
  double get indent => (level - 1) * 14.0;
}

/// Satu halaman daftar kode wilayah.
class KodeWilayahPage {
  const KodeWilayahPage({
    required this.items,
    required this.meta,
    required this.totalAll,
    required this.kecamatanCount,
  });

  factory KodeWilayahPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return KodeWilayahPage(
      items: asMapList(json['data']).map(KodeWilayahRow.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      totalAll: asIntOr(filters['total_all'], 0),
      kecamatanCount: asIntOr(filters['kecamatan_count'], 0),
    );
  }

  final List<KodeWilayahRow> items;
  final PageMeta meta;
  final int totalAll;
  final int kecamatanCount;
}
