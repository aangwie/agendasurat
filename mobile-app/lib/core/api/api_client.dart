import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter/foundation.dart';
import 'package:http/http.dart' as http;

import '../config/app_config.dart';
import 'api_exception.dart';

/// Pembungkus HTTP untuk API Laravel.
///
/// Menyimpan alamat server dan Bearer token, serta mengubah respons galat
/// menjadi [ApiException] berbahasa Indonesia.
class ApiClient {
  ApiClient({String baseUrl = AppConfig.defaultBaseUrl})
      : _baseUrl = normalizeBaseUrl(baseUrl);

  String _baseUrl;
  String? token;

  String get baseUrl => _baseUrl;

  set baseUrl(String value) {
    _baseUrl = normalizeBaseUrl(value);
  }

  /// Pastikan alamat memiliki skema dan tanpa garis miring di akhir.
  static String normalizeBaseUrl(String value) {
    var url = value.trim();
    if (url.isEmpty) {
      return AppConfig.defaultBaseUrl;
    }
    if (!url.startsWith('http://') && !url.startsWith('https://')) {
      url = (kReleaseMode ? 'https://' : 'http://') + url;
    }
    while (url.endsWith('/')) {
      url = url.substring(0, url.length - 1);
    }
    return url;
  }

  /// Gabungkan alamat server dengan path relatif dari server.
  String absoluteUrl(String path) {
    if (path.startsWith('http://') || path.startsWith('https://')) {
      return path;
    }
    return path.startsWith('/') ? '$_baseUrl$path' : '$_baseUrl/$path';
  }

  Uri buildUri(String path, [Map<String, dynamic>? query]) {
    final uri = Uri.parse(absoluteUrl(path));

    if (query == null || query.isEmpty) {
      return uri;
    }

    final params = <String, String>{...uri.queryParameters};

    query.forEach((key, value) {
      if (value == null) {
        return;
      }
      final text = value.toString();
      if (text.isEmpty) {
        return;
      }
      params[key] = text;
    });

    return uri.replace(queryParameters: params);
  }

  /// Aplikasi rilis hanya boleh berbicara dengan server HTTPS.
  void _ensureSecureTransport(Uri uri) {
    if (kReleaseMode && uri.scheme != 'https') {
      throw NetworkException(
        'Server harus menggunakan HTTPS. Periksa alamat server aplikasi.',
      );
    }
  }

  Future<Map<String, dynamic>> get(String path, {Map<String, dynamic>? query}) {
    return _send('GET', path, query: query);
  }

  Future<Map<String, dynamic>> post(String path, {Object? body}) {
    return _send('POST', path, body: body);
  }

  Future<Map<String, dynamic>> put(String path, {Object? body}) {
    return _send('PUT', path, body: body);
  }

  Future<Map<String, dynamic>> delete(String path, {Object? body}) {
    return _send('DELETE', path, body: body);
  }

  /// Kirim formulir multipart (unggah lampiran / logo).
  ///
  /// [fields] dapat berisi nilai tunggal maupun daftar (mis. `bidangs`).
  /// [files] memetakan nama field berkas ke path berkas di perangkat.
  Future<Map<String, dynamic>> multipart(
    String method,
    String path, {
    Map<String, dynamic> fields = const <String, dynamic>{},
    Map<String, String> files = const <String, String>{},
  }) async {
    final uri = buildUri(path);
    _ensureSecureTransport(uri);
    final request = http.MultipartRequest(method, uri);

    request.headers['Accept'] = 'application/json';

    final currentToken = token;
    if (currentToken != null && currentToken.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $currentToken';
    }

    fields.forEach((key, value) {
      if (value == null) {
        return;
      }

      if (value is Iterable) {
        var index = 0;
        for (final item in value) {
          if (item != null) {
            request.fields['$key[$index]'] = item.toString();
            index++;
          }
        }
        return;
      }

      request.fields[key] = value.toString();
    });

    for (final entry in files.entries) {
      if (File(entry.value).existsSync()) {
        request.files.add(
          await http.MultipartFile.fromPath(entry.key, entry.value),
        );
      }
    }

    late http.Response response;

    try {
      final streamed = await request.send().timeout(AppConfig.requestTimeout);
      response = await http.Response.fromStream(streamed);
    } on TimeoutException {
      throw NetworkException(
        'Server tidak merespons. Periksa koneksi dan alamat server.',
      );
    } on SocketException {
      throw NetworkException(
        'Tidak dapat terhubung ke server. Periksa alamat server dan jaringan.',
      );
    } on http.ClientException {
      throw NetworkException(
        'Tidak dapat terhubung ke server. Periksa alamat server dan jaringan.',
      );
    } catch (error) {
      throw NetworkException('Terjadi kesalahan jaringan: $error');
    }

    return _handle(response);
  }

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, dynamic>? query,
    Object? body,
  }) async {
    final uri = buildUri(path, query);
    _ensureSecureTransport(uri);
    final headers = <String, String>{'Accept': 'application/json'};

    if (body != null) {
      headers['Content-Type'] = 'application/json';
    }

    final currentToken = token;
    if (currentToken != null && currentToken.isNotEmpty) {
      headers['Authorization'] = 'Bearer $currentToken';
    }

    late http.Response response;

    try {
      final request = http.Request(method, uri)..headers.addAll(headers);
      if (body != null) {
        request.body = jsonEncode(body);
      }

      final streamed = await request.send().timeout(AppConfig.requestTimeout);
      response = await http.Response.fromStream(streamed);
    } on TimeoutException {
      throw NetworkException(
        'Server tidak merespons. Periksa koneksi dan alamat server.',
      );
    } on SocketException {
      throw NetworkException(
        'Tidak dapat terhubung ke server. Periksa alamat server dan jaringan.',
      );
    } on http.ClientException {
      throw NetworkException(
        'Tidak dapat terhubung ke server. Periksa alamat server dan jaringan.',
      );
    } catch (error) {
      throw NetworkException('Terjadi kesalahan jaringan: $error');
    }

    return _handle(response);
  }

  /// Ubah respons menjadi peta data atau lempar [ApiException].
  Map<String, dynamic> _handle(http.Response response) {
    dynamic decoded;

    if (response.bodyBytes.isNotEmpty) {
      try {
        decoded = jsonDecode(utf8.decode(response.bodyBytes));
      } catch (_) {
        decoded = null;
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      if (decoded is Map<String, dynamic>) {
        return decoded;
      }
      return <String, dynamic>{'data': decoded};
    }

    throw _errorFrom(response, decoded);
  }

  ApiException _errorFrom(http.Response response, dynamic decoded) {
    var message = 'Permintaan gagal (kode ${response.statusCode}).';
    final errors = <String, List<String>>{};

    if (decoded is Map<String, dynamic>) {
      final rawMessage = decoded['message'];
      if (rawMessage is String && rawMessage.trim().isNotEmpty) {
        message = rawMessage;
      }

      final rawErrors = decoded['errors'];
      if (rawErrors is Map) {
        rawErrors.forEach((key, value) {
          if (value is List) {
            errors[key.toString()] =
                value.map((item) => item.toString()).toList();
          }
        });

        // Tampilkan pesan validasi Indonesia yang sudah disiapkan server.
        if (errors.isNotEmpty) {
          message = errors.values.first.first;
        }
      }
    }

    return ApiException(
      message,
      statusCode: response.statusCode,
      errors: errors,
    );
  }
}
