import '../core/api/api_client.dart';
import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import '../models/agenda.dart';
import '../models/agenda_notification.dart';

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

  /// Setujui permintaan peminjaman (khusus administrator).
  Future<String> approve(int id) async {
    final json = await _api.post('/api/v1/agenda/$id/setujui');
    return asStringOr(json['message'], 'Permintaan peminjaman disetujui.');
  }

  /// Tolak permintaan peminjaman beserta alasan opsional (khusus admin).
  Future<String> reject(int id, {String? note}) async {
    final json = await _api.post(
      '/api/v1/agenda/$id/tolak',
      body: <String, dynamic>{'review_note': note},
    );
    return asStringOr(json['message'], 'Permintaan peminjaman ditolak.');
  }

  /// Tandai kendaraan sudah kembali (dipinjam -> tersedia).
  Future<String> markReturned(
    int id, {
    required DateTime tanggalKembali,
  }) async {
    final json = await _api.post(
      '/api/v1/agenda/$id/kembali',
      body: <String, dynamic>{
        'tanggal_kembali': toApiDate(tanggalKembali),
      },
    );
    return asStringOr(
      json['message'],
      'Kendaraan ditandai tersedia.',
    );
  }

  /// Batalkan konfirmasi kendaraan kembali (tersedia -> dipinjam).
  Future<String> cancelReturn(int id) async {
    final json = await _api.post('/api/v1/agenda/$id/batal-kembali');
    return asStringOr(
      json['message'],
      'Konfirmasi pengembalian kendaraan dibatalkan.',
    );
  }

  /// Notifikasi menu Agenda yang belum dilihat (balon tab & notifikasi lokal).
  Future<AgendaNotificationBatch> notifications() async {
    final json = await _api.get('/api/v1/agenda/notifications');
    return AgendaNotificationBatch.fromJson(json);
  }

  /// Tandai notifikasi agenda sudah dilihat sehingga balon tab hilang.
  Future<void> markNotificationsSeen() async {
    await _api.post('/api/v1/agenda/notifications/seen');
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
