import 'package:flutter/material.dart';

import '../core/state/app_scope.dart';
import '../core/theme/app_colors.dart';
import '../core/utils/formatters.dart';
import '../core/widgets/app_card.dart';
import '../core/widgets/app_logo.dart';
import '../core/widgets/empty_state.dart';
import '../core/widgets/section_header.dart';
import '../core/widgets/stat_card.dart';
import '../core/widgets/status_badge.dart';
import '../models/dashboard_data.dart';
import 'agenda/agenda_screen.dart';
import 'classification/classification_screen.dart';
import 'jadwal/jadwal_screen.dart';
import 'letters/incoming_letters_screen.dart';
import 'letters/widgets/incoming_letter_tile.dart';

/// Beranda aplikasi: ringkasan surat, agenda, dan jadwal dari server.
class DashboardScreen extends StatefulWidget {
  const DashboardScreen({super.key});

  @override
  State<DashboardScreen> createState() => _DashboardScreenState();
}

class _DashboardScreenState extends State<DashboardScreen> {
  DashboardData? _data;
  bool _loading = true;
  String? _error;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _load();
      }
    });
  }

  Future<void> _load() async {
    try {
      final data = await AppScope.of(context).dashboard.fetch();
      if (!mounted) {
        return;
      }
      setState(() {
        _data = data;
        _loading = false;
        _error = null;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _loading = false;
        _error = error.toString();
      });
    }
  }

  void _open(Widget screen) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => screen),
    );
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      body: SafeArea(
        top: false,
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: EdgeInsets.zero,
            children: <Widget>[
              _header(context),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.all(40),
                  child: Center(child: CircularProgressIndicator()),
                )
              else if (_error != null)
                ErrorView(message: _error!, onRetry: _load)
              else if (_data != null)
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 16, 16, 24),
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      _statsGrid(_data!),
                      const SizedBox(height: 22),
                      const SectionHeader(
                        title: 'Aksi Cepat',
                        subtitle: 'Pintasan menu yang sering dipakai',
                      ),
                      const SizedBox(height: 10),
                      _quickActions(context),
                      const SizedBox(height: 22),
                      SectionHeader(
                        title: 'Surat Masuk Terbaru',
                        subtitle: 'Diurutkan dari tanggal diterima',
                        actionLabel: 'Lihat semua',
                        onAction: () => _open(const IncomingLettersScreen()),
                      ),
                      const SizedBox(height: 10),
                      ..._recentLetters(context, _data!),
                      const SizedBox(height: 22),
                      SectionHeader(
                        title: 'Agenda Mendatang',
                        subtitle: 'Peminjaman ruangan & kendaraan',
                        actionLabel: 'Lihat semua',
                        onAction: () => _open(const AgendaScreen()),
                      ),
                      const SizedBox(height: 10),
                      ..._upcomingAgendas(context, _data!),
                      const SizedBox(height: 22),
                      SectionHeader(
                        title: 'Jadwal Kegiatan',
                        subtitle: 'Kegiatan dengan notifikasi WhatsApp',
                        actionLabel: 'Lihat semua',
                        onAction: () => _open(const JadwalScreen()),
                      ),
                      const SizedBox(height: 10),
                      ..._upcomingJadwals(context, _data!),
                    ],
                  ),
                ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _header(BuildContext context) {
    final theme = Theme.of(context);
    final session = AppScope.of(context).session;
    final user = _data?.user ?? session.user;
    final institution = session.institution;
    final topPadding = MediaQuery.of(context).padding.top;

    return Container(
      padding: EdgeInsets.fromLTRB(20, topPadding + 14, 20, 24),
      decoration: const BoxDecoration(
        gradient: AppColors.brandGradient,
        borderRadius: BorderRadius.vertical(bottom: Radius.circular(26)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Expanded(
                child: AppLogo(
                  onDark: true,
                  title: institution?.name ?? 'Agenda Surat',
                  subtitle: institution?.government ?? 'Tata Usaha Digital',
                ),
              ),
              const SizedBox(width: 10),
              Container(
                width: 42,
                height: 42,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  shape: BoxShape.circle,
                  color: Colors.white.withOpacity(0.10),
                  border: Border.all(color: Colors.white.withOpacity(0.22)),
                ),
                child: Text(
                  user?.initials ?? '?',
                  style: theme.textTheme.labelLarge?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
            ],
          ),
          const SizedBox(height: 22),
          Text(
            '${_data?.greeting ?? greetingForHour(DateTime.now().hour)},',
            style: theme.textTheme.bodyMedium?.copyWith(
              color: Colors.white.withOpacity(0.7),
            ),
          ),
          const SizedBox(height: 2),
          Text(
            user?.name ?? 'Pengguna',
            style: theme.textTheme.headlineSmall?.copyWith(
              color: Colors.white,
            ),
          ),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Icon(
                Icons.event_rounded,
                size: 14,
                color: Colors.white.withOpacity(0.6),
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  _data?.today ?? formatTanggalLengkap(DateTime.now()),
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: Colors.white.withOpacity(0.7),
                  ),
                ),
              ),
              if (user != null)
                StatusBadge(
                  label: user.isAdmin ? 'Administrator' : user.bidangLabel,
                  color: AppColors.rose400,
                  dense: true,
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _statsGrid(DashboardData data) {
    final rows = <Widget>[];

    for (var index = 0; index < data.stats.length; index += 2) {
      final first = data.stats[index];
      final second =
          index + 1 < data.stats.length ? data.stats[index + 1] : null;

      rows.add(
        IntrinsicHeight(
          child: Row(
            crossAxisAlignment: CrossAxisAlignment.stretch,
            children: <Widget>[
              Expanded(child: _statCard(first)),
              const SizedBox(width: 10),
              Expanded(
                child: second == null
                    ? const SizedBox.shrink()
                    : _statCard(second),
              ),
            ],
          ),
        ),
      );

      if (index + 2 < data.stats.length) {
        rows.add(const SizedBox(height: 10));
      }
    }

    return Column(children: rows);
  }

  Widget _statCard(DashboardStat stat) {
    final icon = switch (stat.key) {
      'incoming' => Icons.move_to_inbox_rounded,
      'outgoing' => Icons.send_rounded,
      'task' => Icons.assignment_outlined,
      _ => Icons.description_outlined,
    };

    return StatCard(
      label: stat.label,
      value: stat.value,
      hint: stat.hint,
      delta: stat.delta,
      accent: stat.accent,
      icon: icon,
    );
  }

  Widget _quickActions(BuildContext context) {
    return AppCard(
      padding: const EdgeInsets.symmetric(horizontal: 6, vertical: 12),
      child: Row(
        children: <Widget>[
          _quickAction(
            context,
            Icons.move_to_inbox_rounded,
            'Surat Masuk',
            AppColors.rose600,
            () => _open(const IncomingLettersScreen()),
          ),
          _quickAction(
            context,
            Icons.event_available_rounded,
            'Agenda',
            AppColors.navy900,
            () => _open(const AgendaScreen()),
          ),
          _quickAction(
            context,
            Icons.event_note_rounded,
            'Jadwal',
            AppColors.amber600,
            () => _open(const JadwalScreen()),
          ),
          _quickAction(
            context,
            Icons.folder_copy_outlined,
            'Klasifikasi',
            AppColors.violet600,
            () => _open(const ClassificationScreen()),
          ),
        ],
      ),
    );
  }

  Widget _quickAction(
    BuildContext context,
    IconData icon,
    String label,
    Color color,
    VoidCallback onTap,
  ) {
    final theme = Theme.of(context);

    return Expanded(
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 8, horizontal: 2),
          child: Column(
            children: <Widget>[
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: color.withOpacity(0.10),
                  borderRadius: BorderRadius.circular(12),
                ),
                child: Icon(icon, color: color, size: 20),
              ),
              const SizedBox(height: 6),
              Text(
                label,
                textAlign: TextAlign.center,
                style: theme.textTheme.labelSmall,
              ),
            ],
          ),
        ),
      ),
    );
  }

  List<Widget> _recentLetters(BuildContext context, DashboardData data) {
    if (data.recentLetters.isEmpty) {
      return const <Widget>[
        _EmptyHint(text: 'Belum ada surat masuk yang tercatat.'),
      ];
    }

    return data.recentLetters
        .map(
          (letter) => Padding(
            padding: const EdgeInsets.only(bottom: 10),
            child: IncomingLetterTile(
              letter: letter,
              onTap: () => _open(const IncomingLettersScreen()),
            ),
          ),
        )
        .toList();
  }

  List<Widget> _upcomingAgendas(BuildContext context, DashboardData data) {
    if (data.upcomingAgendas.isEmpty) {
      return const <Widget>[
        _EmptyHint(text: 'Tidak ada agenda mendatang.'),
      ];
    }

    final theme = Theme.of(context);

    return data.upcomingAgendas.map((agenda) {
      final date = agenda.date;

      return Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: AppCard(
          padding: const EdgeInsets.all(12),
          onTap: () => _open(const AgendaScreen()),
          child: Row(
            children: <Widget>[
              Container(
                width: 44,
                height: 44,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: AppColors.rose600.withOpacity(0.08),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Text(
                      date == null ? '—' : '${date.day}',
                      style: theme.textTheme.titleSmall?.copyWith(
                        color: AppColors.rose600,
                      ),
                    ),
                    Text(
                      date == null
                          ? ''
                          : formatBulanSingkat(date.month).toUpperCase(),
                      style: theme.textTheme.labelSmall?.copyWith(
                        color: AppColors.rose600,
                        fontSize: 9,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      agenda.participants,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall,
                    ),
                    Text(
                      '${agenda.jamRange} · ${agenda.tempatLabel}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
              Icon(
                Icons.chevron_right_rounded,
                size: 18,
                color: theme.colorScheme.onSurfaceVariant,
              ),
            ],
          ),
        ),
      );
    }).toList();
  }

  List<Widget> _upcomingJadwals(BuildContext context, DashboardData data) {
    if (data.upcomingJadwals.isEmpty) {
      return const <Widget>[
        _EmptyHint(text: 'Tidak ada jadwal kegiatan mendatang.'),
      ];
    }

    final theme = Theme.of(context);

    return data.upcomingJadwals.map((jadwal) {
      return Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: AppCard(
          padding: const EdgeInsets.all(12),
          onTap: () => _open(const JadwalScreen()),
          child: Row(
            children: <Widget>[
              Container(
                width: 44,
                height: 44,
                alignment: Alignment.center,
                decoration: BoxDecoration(
                  color: AppColors.amber600.withOpacity(0.08),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(
                  Icons.event_note_rounded,
                  size: 20,
                  color: AppColors.amber600,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      jadwal.acara,
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall,
                    ),
                    Text(
                      '${jadwal.tanggalLabel} · ${jadwal.jamLabel}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
              ),
              Icon(
                Icons.chevron_right_rounded,
                size: 18,
                color: theme.colorScheme.onSurfaceVariant,
              ),
            ],
          ),
        ),
      );
    }).toList();
  }
}

/// Keterangan kecil saat daftar ringkas pada dashboard kosong.
class _EmptyHint extends StatelessWidget {
  const _EmptyHint({required this.text});

  final String text;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 18),
      child: Row(
        children: <Widget>[
          Icon(
            Icons.inbox_outlined,
            size: 18,
            color: theme.colorScheme.onSurfaceVariant,
          ),
          const SizedBox(width: 8),
          Expanded(child: Text(text, style: theme.textTheme.bodySmall)),
        ],
      ),
    );
  }
}
