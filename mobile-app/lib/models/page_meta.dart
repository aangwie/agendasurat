import '../core/utils/json_utils.dart';

/// Metadata pagination dari Laravel (`data` + `meta`).
class PageMeta {
  const PageMeta({
    required this.currentPage,
    required this.lastPage,
    required this.perPage,
    required this.total,
  });

  factory PageMeta.fromJson(Map<String, dynamic>? json) {
    if (json == null || json.isEmpty) {
      return empty;
    }

    return PageMeta(
      currentPage: asIntOr(json['current_page'], 1),
      lastPage: asIntOr(json['last_page'], 1),
      perPage: asIntOr(json['per_page'], 10),
      total: asIntOr(json['total'], 0),
    );
  }

  static const PageMeta empty = PageMeta(
    currentPage: 1,
    lastPage: 1,
    perPage: 10,
    total: 0,
  );

  final int currentPage;
  final int lastPage;
  final int perPage;
  final int total;

  bool get hasMore => currentPage < lastPage;
}
