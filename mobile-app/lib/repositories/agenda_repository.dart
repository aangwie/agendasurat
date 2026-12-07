import '../core/api/api_client.dart';
import '../core/utils/json_utils.dart';
import '../models/agenda.dart';

/// Agenda kegiatan & peminjaman ruangan/kendaraan.
class AgendaRepository {
  AgendaRepository(this._api);

  final ApiClient _api;

  Future<AgendaPage> fetch({
    String search = '',
    int page = 1,
    int perPage = 10,
  }) async {
    final json = await _api.get(
      '/api/v1/agenda',
      query: <String, dynamic>{
        'q': search,
        'page': page,
        'per_page': perPage,
      },
    );

    return AgendaPage.fromJson(json);
  }

  Future<Agenda> find(int id) async {
    final json = await _api.get('/api/v1/agenda/$id');
    return Agenda.fromJson(asMap(json['data']));
  }

  Future<Agenda> create(Map<String, dynamic> payload) async {
    final json = await _api.post('/api/v1/agenda', body: payload);
    return Agenda.fromJson(asMap(json['data']));
  }

  Future<Agenda> update(int id, Map<String, dynamic> payload) async {
    final json = await _api.put('/api/v1/agenda/$id', body: payload);
    return Agenda.fromJson(asMap(json['data']));
  }

  Future<String> delete(int id) async {
    final json = await _api.delete('/api/v1/agenda/$id');
    return asStringOr(json['message'], 'Agenda berhasil dihapus.');
  }

  Future<List<AgendaBooking>> availability({
    required String tanggal,
    required String jenis,
    int? kecuali,
  }) async {
    final json = await _api.get(
      '/api/v1/agenda/ketersediaan',
      query: <String, dynamic>{
        'tanggal': tanggal,
        'jenis': jenis,
        'kecuali': kecuali,
      },
    );

    return asMapList(json['bookings']).map(AgendaBooking.fromJson).toList();
  }
}
