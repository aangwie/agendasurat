import '../core/api/api_client.dart';
import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import '../models/letter_number_request.dart';
import '../models/numbered_letter.dart';

/// Permintaan nomor surat keluar / surat tugas untuk aplikasi Android.
class LetterNumberRequestRepository {
  LetterNumberRequestRepository(this._api);

  final ApiClient _api;

  /// Antrean permintaan (administrator) atau riwayat milik akun (bidang).
  Future<LetterNumberRequestList> fetch(LetterModule module) async {
    final json = await _api.get(
      '/api/v1/permintaan-nomor',
      query: <String, dynamic>{'letter_type': module.requestType},
    );

    return LetterNumberRequestList.fromJson(json);
  }

  Future<LetterNumberRequest> create({
    required LetterModule module,
    required String letterPrefix,
    required String subject,
    required DateTime letterDate,
    String? attachmentPath,
  }) async {
    final fields = <String, dynamic>{
      'letter_type': module.requestType,
      'letter_prefix': letterPrefix.trim(),
      'subject': subject.trim(),
      'letter_date': toApiDate(letterDate),
    };

    final json = attachmentPath == null
        ? await _api.post('/api/v1/permintaan-nomor', body: fields)
        : await _api.multipart(
            'POST',
            '/api/v1/permintaan-nomor',
            fields: fields,
            files: <String, String>{'attachment': attachmentPath},
          );

    return LetterNumberRequest.fromJson(asMap(json['data']));
  }

  Future<LetterNumberRequest> update({
    required int id,
    required String letterPrefix,
    required String subject,
    required DateTime letterDate,
    String? attachmentPath,
    bool removeAttachment = false,
  }) async {
    final fields = <String, dynamic>{
      'letter_prefix': letterPrefix.trim(),
      'subject': subject.trim(),
      'letter_date': toApiDate(letterDate),
    };

    if (removeAttachment) {
      fields['remove_attachment'] = '1';
    }

    final json = attachmentPath == null && !removeAttachment
        ? await _api.put('/api/v1/permintaan-nomor/$id', body: fields)
        : await _api.multipart(
            'POST',
            '/api/v1/permintaan-nomor/$id',
            fields: <String, dynamic>{...fields, '_method': 'PUT'},
            files: attachmentPath == null
                ? const <String, String>{}
                : <String, String>{'attachment': attachmentPath},
          );

    return LetterNumberRequest.fromJson(asMap(json['data']));
  }

  Future<String> remove(int id) async {
    final json = await _api.delete('/api/v1/permintaan-nomor/$id');
    return asStringOr(json['message'], 'Permintaan nomor surat dihapus.');
  }
}
