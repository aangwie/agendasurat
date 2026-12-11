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

  /// Data popup disposisi: bidang tujuan & riwayat terakhir.
  Future<DispositionData> disposition(int id) async {
    final json = await _api.get('/api/v1/surat-masuk/$id/disposisi');
    return DispositionData.fromJson(json);
  }

  /// Kirim disposisi ke bidang terpilih, dengan lampiran opsional.
  Future<DispositionResult> sendDisposition(
    int id, {
    required List<String> bidangs,
    String? attachmentPath,
  }) async {
    final json = await _api.multipart(
      'POST',
      '/api/v1/surat-masuk/$id/disposisi',
      fields: <String, dynamic>{'bidangs': bidangs},
      files: attachmentPath == null
          ? const <String, String>{}
          : <String, String>{'attachment': attachmentPath},
    );

    return DispositionResult.fromJson(json);
  }

  /// Batalkan disposisi pada satu bidang.
  Future<String> cancelDisposition(
    int id, {
    required String kodeBidang,
    String? reason,
    bool notify = true,
  }) async {
    final json = await _api.delete(
      '/api/v1/surat-masuk/$id/disposisi',
      body: <String, dynamic>{
        'kode_bidang': kodeBidang,
        'reason': reason,
        'notify': notify ? 1 : 0,
      },
    );

    return asStringOr(json['message'], 'Disposisi dibatalkan.');
  }

  /// Unggah/ganti lampiran surat.
  Future<AttachmentInfo> uploadAttachment(int id, String path) async {
    final json = await _api.multipart(
      'POST',
      '/api/v1/surat-masuk/$id/lampiran',
      files: <String, String>{'attachment': path},
    );

    return AttachmentInfo.fromJson(asMap(json['attachment']));
  }

  /// Hapus lampiran surat.
  Future<String> removeAttachment(int id) async {
    final json = await _api.delete('/api/v1/surat-masuk/$id/lampiran');
    return asStringOr(json['message'], 'Lampiran surat dihapus.');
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

  /// Opsi formulir (tahun, bulan, kode, bidang pemilik).
  Future<NumberedLetterMeta> meta() async {
    final json = await _api.get('${module.endpoint}/meta');
    return NumberedLetterMeta.fromJson(json);
  }

  Future<NumberedLetter> create(Map<String, dynamic> payload) async {
    final json = await _api.post(module.endpoint, body: payload);
    return NumberedLetter.fromJson(asMap(json['data']));
  }

  Future<NumberedLetter> update(int id, Map<String, dynamic> payload) async {
    final json = await _api.put('${module.endpoint}/$id', body: payload);
    return NumberedLetter.fromJson(asMap(json['data']));
  }

  Future<String> remove(int id) async {
    final json = await _api.delete('${module.endpoint}/$id');
    return asStringOr(json['message'], 'Surat berhasil dihapus.');
  }
}
