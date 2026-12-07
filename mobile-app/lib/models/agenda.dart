import '../core/utils/formatters.dart';
import '../core/utils/json_utils.dart';
import 'page_meta.dart';

/// Agenda kegiatan / peminjaman ruangan & kendaraan.
class Agenda {
  const Agenda({
    required this.id,
    required this.dateLabel,
    required this.jamRange,
    required this.place,
    required this.tempatLabel,
    required this.jenisPinjaman,
    required this.jenisLabel,
    required this.personInCharge,
    required this.participants,
    required this.jumlahPesertaLabel,
    this.date,
    this.dayLabel,
    this.jamMulai,
    this.jamSelesai,
    this.status,
    this.statusLabel,
    this.tujuan,
    this.keterangan,
    this.jumlahPeserta,
  });

  factory Agenda.fromJson(Map<String, dynamic> json) {
    return Agenda(
      id: asIntOr(json['id'], 0),
      date: parseTanggal(asString(json['date'])),
      dateLabel: asStringOr(json['date_label'], '—'),
      dayLabel: asString(json['day_label']),
      jamMulai: asString(json['jam_mulai']),
      jamSelesai: asString(json['jam_selesai']),
      jamRange: asStringOr(json['jam_range'], '—'),
      place: asStringOr(json['place'], '—'),
      tempatLabel: asStringOr(json['tempat_label'], '—'),
      jenisPinjaman: asStringOr(json['jenis_pinjaman'], ''),
      jenisLabel: asStringOr(json['jenis_label'], '—'),
      status: asString(json['status']),
      statusLabel: asString(json['status_label']),
      tujuan: asString(json['tujuan']),
      keterangan: asString(json['keterangan']),
      personInCharge: asStringOr(json['person_in_charge'], '—'),
      participants: asStringOr(json['participants'], '—'),
      jumlahPeserta: asInt(json['jumlah_peserta']),
      jumlahPesertaLabel: asStringOr(json['jumlah_peserta_label'], '—'),
    );
  }

  final int id;
  final DateTime? date;
  final String dateLabel;
  final String? dayLabel;
  final String? jamMulai;
  final String? jamSelesai;
  final String jamRange;
  final String place;
  final String tempatLabel;
  final String jenisPinjaman;
  final String jenisLabel;
  final String? status;
  final String? statusLabel;
  final String? tujuan;
  final String? keterangan;
  final String personInCharge;
  final String participants;
  final int? jumlahPeserta;
  final String jumlahPesertaLabel;

  bool get isKendaraan => jenisPinjaman == 'kendaraan';

  bool get isRuangan => jenisPinjaman == 'ruangan';

  bool get isDipinjam => status == 'dipinjam';
}

/// Satu halaman daftar agenda.
class AgendaPage {
  const AgendaPage({
    required this.items,
    required this.meta,
    required this.total,
    required this.upcoming,
  });

  final List<Agenda> items;
  final PageMeta meta;
  final int total;
  final int upcoming;

  factory AgendaPage.fromJson(Map<String, dynamic> json) {
    final filters = asMap(json['filters']);

    return AgendaPage(
      items: asMapList(json['data']).map(Agenda.fromJson).toList(),
      meta: PageMeta.fromJson(asMap(json['meta'])),
      total: asIntOr(filters['total'], 0),
      upcoming: asIntOr(filters['upcoming'], 0),
    );
  }
}

/// Pemakaian tempat/kendaraan pada satu tanggal.
class AgendaBooking {
  const AgendaBooking({
    required this.id,
    required this.place,
    required this.acara,
    this.date,
    this.jamMulai,
    this.jamSelesai,
    this.status,
  });

  factory AgendaBooking.fromJson(Map<String, dynamic> json) {
    return AgendaBooking(
      id: asIntOr(json['id'], 0),
      place: asStringOr(json['place'], '—'),
      acara: asStringOr(json['acara'], '—'),
      date: asString(json['date']),
      jamMulai: asString(json['jam_mulai']),
      jamSelesai: asString(json['jam_selesai']),
      status: asString(json['status']),
    );
  }

  final int id;
  final String place;
  final String acara;
  final String? date;
  final String? jamMulai;
  final String? jamSelesai;
  final String? status;

  String get jamRange {
    if (jamMulai == null && jamSelesai == null) {
      return 'sepanjang hari';
    }
    return '${formatJam(jamMulai)} – ${formatJam(jamSelesai)}';
  }
}
