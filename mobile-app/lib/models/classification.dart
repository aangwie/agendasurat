import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Satu baris klasifikasi surat (Permendagri 83/2022).
class ClassificationRow {
  const ClassificationRow({
    required this.code,
    required this.name,
    required this.level,
    required this.levelLabel,
    required this.matched,
    this.parent,
  });

  factory ClassificationRow.fromJson(Map<String, dynamic> json) {
    return ClassificationRow(
      code: asStringOr(json['code'], '—'),
      name: asStringOr(json['name'], '—'),
      level: asIntOr(json['level'], 1),
      levelLabel: asStringOr(json['level_label'], 'Kategori'),
      parent: asString(json['parent']),
      matched: asBool(json['matched'], fallback: true),
    );
  }

  final String code;
  final String name;
  final int level;
  final String levelLabel;
  final String? parent;
  final bool matched;

  /// Indentasi tampilan sesuai kedalaman hierarki.
  double get indent => (level - 1) * 14.0;
}

/// Satu halaman daftar klasifikasi.
class ClassificationPage {
  const ClassificationPage({
    required this.items,
    required this.meta,
    required this.scope,
    required this.scopeLabel,
    required this.counts,
  });

  final List<ClassificationRow> items;
  final PageMeta meta;
  final String scope;
  final String scopeLabel;
  final Map<String, int> counts;

  factory ClassificationPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);
    final rawCounts = asMap(filters['counts']);

    return ClassificationPage(
      items: asMapList(json['data']).map(ClassificationRow.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      scope: asStringOr(filters['scope'], 'pemda'),
      scopeLabel: asStringOr(filters['scope_label'], 'Pemerintah Daerah'),
      counts: rawCounts.map(
        (key, value) => MapEntry(key, asIntOr(value, 0)),
      ),
    );
  }
}
