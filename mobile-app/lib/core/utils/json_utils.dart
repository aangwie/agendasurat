/// Pembantu konversi nilai JSON yang toleran terhadap null.
library;

String? asString(dynamic value) {
  if (value == null) {
    return null;
  }
  if (value is String) {
    return value;
  }
  return value.toString();
}

String asStringOr(dynamic value, String fallback) => asString(value) ?? fallback;

int? asInt(dynamic value) {
  if (value == null) {
    return null;
  }
  if (value is int) {
    return value;
  }
  if (value is double) {
    return value.round();
  }
  if (value is num) {
    return value.toInt();
  }
  return int.tryParse(value.toString());
}

int asIntOr(dynamic value, int fallback) => asInt(value) ?? fallback;

bool asBool(dynamic value, {bool fallback = false}) {
  if (value == null) {
    return fallback;
  }
  if (value is bool) {
    return value;
  }
  if (value is num) {
    return value != 0;
  }
  final text = value.toString().toLowerCase();
  return text == '1' || text == 'true' || text == 'yes';
}

Map<String, dynamic> asMap(dynamic value) {
  if (value is Map<String, dynamic>) {
    return value;
  }
  if (value is Map) {
    return value.map((key, item) => MapEntry(key.toString(), item));
  }
  return <String, dynamic>{};
}

List<dynamic> asList(dynamic value) {
  if (value is List) {
    return value;
  }
  return const <dynamic>[];
}

/// Daftar objek JSON.
List<Map<String, dynamic>> asMapList(dynamic value) {
  return asList(value)
      .whereType<Object>()
      .map((item) => asMap(item))
      .where((item) => item.isNotEmpty)
      .toList();
}

/// Daftar teks.
List<String> asStringList(dynamic value) {
  return asList(value).map((item) => asStringOr(item, '')).toList();
}
