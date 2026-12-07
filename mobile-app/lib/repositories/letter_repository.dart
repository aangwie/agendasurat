import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/incoming_letter.dart';
import '../models/numbered_letter.dart';
import '../models/page_meta.dart';

/// Surat masuk (baca untuk semua akun, tulis untuk Subbag Umum & admin).
class IncomingLetterRepository {
  IncomingLetterRepository(this._api);

  final ApiClient _api;

  Future<IncomingLetterPage> fetch({
    int? year,
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      '/api/v1/surat-masuk',
      query: <String, dynamic>{
        'tahun': year,
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return IncomingLetterPage(
      items: asMapList(json['data']).map(IncomingLetter.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      filters: IncomingFilters.fromJson(asMap(json['filters'])),
    );
  }

  Future<IncomingLetter> find(int id) async {
    final json = await _api.get('/api/v1/surat-masuk/$id');
    return IncomingLetter.fromJson(asMap(json['data']));
  }

  Future<IncomingLetter> create(Map<String, dynamic> payload) async {
    final json = await _api.post('/api/v1/surat-masuk', body: payload);
    return IncomingLetter.fromJson(asMap(json['data']));
  }

  Future<IncomingLetter> update(int id, Map<String, dynamic> payload) async {
    final json = await _api.put('/api/v1/surat-masuk/$id', body: payload);
    return IncomingLetter.fromJson(asMap(json['data']));
  }

  Future<String> delete(int id) async {
    final json = await _api.delete('/api/v1/surat-masuk/$id');
    return asStringOr(json['message'], 'Surat masuk berhasil dihapus.');
  }
}

/// Arsip surat bernomor: surat keluar, surat tugas, dan SK Kadis.
class NumberedLetterRepository {
  NumberedLetterRepository(this._api, this.module);

  final ApiClient _api;
  final LetterModule module;

  Future<NumberedLetterPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      module.endpoint,
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return NumberedLetterPage.fromJson(json);
  }

  Future<NumberedLetter> find(int id) async {
    final json = await _api.get('${module.endpoint}/$id');
    return NumberedLetter.fromJson(asMap(json['data']));
  }
}
