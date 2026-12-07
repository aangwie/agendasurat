import '../core/utils/json_utils.dart';
import 'agenda.dart';
import 'incoming_letter.dart';
import 'jadwal.dart';
import 'user.dart';

/// Kartu ringkasan pada dashboard.
class DashboardStat {
  const DashboardStat({
    required this.key,
    required this.label,
    required this.value,
    required this.delta,
    required this.hint,
    required this.accent,
  });

  factory DashboardStat.fromJson(Map<String, dynamic> json) {
    return DashboardStat(
      key: asStringOr(json['key'], ''),
      label: asStringOr(json['label'], '—'),
      value: asIntOr(json['value'], 0),
      delta: asStringOr(json['delta'], ''),
      hint: asStringOr(json['hint'], ''),
      accent: asStringOr(json['accent'], 'zinc'),
    );
  }

  final String key;
  final String label;
  final int value;
  final String delta;
  final String hint;
  final String accent;
}

/// Data beranda aplikasi.
class DashboardData {
  const DashboardData({
    required this.greeting,
    required this.today,
    required this.stats,
    required this.recentLetters,
    required this.upcomingAgendas,
    required this.upcomingJadwals,
    this.user,
    this.serverTime,
  });

  factory DashboardData.fromJson(Map<String, dynamic> json) {
    return DashboardData(
      greeting: asStringOr(json['greeting'], 'Selamat datang'),
      today: asStringOr(json['today'], ''),
      serverTime: asString(json['server_time']),
      user: json['user'] is Map<String, dynamic>
          ? User.fromJson(asMap(json['user']))
          : null,
      stats: asMapList(json['stats']).map(DashboardStat.fromJson).toList(),
      recentLetters: asMapList(json['recent_letters'])
          .map(IncomingLetter.fromJson)
          .toList(),
      upcomingAgendas:
          asMapList(json['upcoming_agendas']).map(Agenda.fromJson).toList(),
      upcomingJadwals: asMapList(json['upcoming_jadwals'])
          .map(JadwalKegiatan.fromJson)
          .toList(),
    );
  }

  final String greeting;
  final String today;
  final String? serverTime;
  final User? user;
  final List<DashboardStat> stats;
  final List<IncomingLetter> recentLetters;
  final List<Agenda> upcomingAgendas;
  final List<JadwalKegiatan> upcomingJadwals;
}
