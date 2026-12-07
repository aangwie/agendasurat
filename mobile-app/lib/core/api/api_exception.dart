/// Kesalahan yang dapat ditampilkan langsung ke pengguna.
class ApiException implements Exception {
  ApiException(
    this.message, {
    this.statusCode,
    this.errors = const <String, List<String>>{},
  });

  final String message;
  final int? statusCode;
  final Map<String, List<String>> errors;

  bool get isUnauthorized => statusCode == 401;

  bool get isValidation => statusCode == 422;

  /// Pesan kesalahan pertama untuk satu kolom formulir.
  String? errorFor(String field) {
    final list = errors[field];
    if (list == null || list.isEmpty) {
      return null;
    }
    return list.first;
  }

  @override
  String toString() => message;
}

/// Kesalahan jaringan (server mati, alamat salah, atau tanpa internet).
class NetworkException extends ApiException {
  NetworkException(super.message) : super(statusCode: null);
}
