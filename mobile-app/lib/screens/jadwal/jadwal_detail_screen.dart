import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/jadwal.dart';
import 'jadwal_form_screen.dart';

/// Rincian jadwal kegiatan beserta pegawai peserta.
class JadwalDetailScreen extends StatefulWidget {
  const JadwalDetailScreen({super.key, required this.jadwal});

  final JadwalKegiatan jadwal;

  @override
  State<JadwalDetailScreen> createState() => _JadwalDetailScreenState();
}

class _JadwalDetailScreenState extends State<JadwalDetailScreen> {
  JadwalKegiatan? _detail;
  bool _loading = true;
  String? _error;

  JadwalKegiatan get _jadwal => _detail ?? widget.jadwal;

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
      final jadwal = await AppScope.of(context).jadwal.find(_jadwal.id);
      if (!mounted) {
        return;
      }
      setState(() {
        _detail = jadwal;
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

  Future<void> _edit() async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => JadwalFormScreen(jadwal: _jadwal),
      ),
    );

    if (saved == true && mounted) {
      Navigator.of(context).pop(true);
    }
  }

  Future<void> _confirmDelete() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus jadwal?'),
        content: Text(
          'Jadwal "${_jadwal.acara}" akan dihapus beserta rencana '
          'notifikasinya.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);

    try {
      final message = await AppScope.of(context).jadwal.remove(_jadwal.id);
      navigator.pop(true);
      messenger.showSnackBar(SnackBar(content: Text(message)));
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final canManage = AppScope.of(context).session.user?.isAdmin == true;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Detail Jadwal'),
        actions: <Widget>[
          if (canManage)
            PopupMenuButton<String>(
              tooltip: 'Aksi jadwal',
              onSelected: (value) {
                if (value == 'edit') {
                  _edit();
                } else if (value == 'delete') {
                  _confirmDelete();
                }
              },
              itemBuilder: (context) => const <PopupMenuEntry<String>>[
                PopupMenuItem<String>(value: 'edit', child: Text('Ubah jadwal')),
                PopupMenuItem<String>(value: 'delete', child: Text('Hapus jadwal')),
              ],
            ),
        ],
      ),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
            children: <Widget>[
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: ErrorView(
                    message: _error!,
                    onRetry: _load,
                    compact: true,
                  ),
                ),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 12),
                  child: LinearProgressIndicator(),
                ),
              AppCard(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    StatusBadge(
                      label: _jadwal.tanggalLabel,
                      color: AppColors.amber600,
                      icon: Icons.event_rounded,
                    ),
                    const SizedBox(height: 12),
                    Text(_jadwal.acara, style: theme.textTheme.titleLarge),
                    const SizedBox(height: 8),
                    Row(
                      children: <Widget>[
                        Icon(
                          Icons.schedule_rounded,
                          size: 15,
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                        const SizedBox(width: 6),
                        Text(
                          _jadwal.jamLabel,
                          style: theme.textTheme.bodyMedium,
                        ),
                        const SizedBox(width: 14),
                        Icon(
                          Icons.place_outlined,
                          size: 15,
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                        const SizedBox(width: 6),
                        Expanded(
                          child: Text(
                            _jadwal.tempat,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodyMedium,
                          ),
                        ),
                      ],
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    const SectionHeader(title: 'Informasi Kegiatan'),
                    const SizedBox(height: 6),
                    InfoRow(
                      label: 'Tanggal',
                      value: _jadwal.tanggalLabel,
                      icon: Icons.event_rounded,
                    ),
                    InfoRow(
                      label: 'Jam',
                      value: _jadwal.jamLabel,
                      icon: Icons.schedule_rounded,
                    ),
                    InfoRow(
                      label: 'Tempat',
                      value: _jadwal.tempat,
                      icon: Icons.place_outlined,
                    ),
                    InfoRow(
                      label: 'Peserta',
                      value: '${_jadwal.pegawaiCount} pegawai',
                      icon: Icons.groups_outlined,
                    ),
                    if (_jadwal.createdBy != null)
                      InfoRow(
                        label: 'Dicatat oleh',
                        value: _jadwal.createdBy!,
                        icon: Icons.person_outline_rounded,
                      ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              _pegawaiCard(context),
            ],
          ),
        ),
      ),
    );
  }

  Widget _pegawaiCard(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          SectionHeader(
            title: 'Pegawai Peserta',
            subtitle: '${_jadwal.pegawai.length} pegawai diundang',
          ),
          const SizedBox(height: 8),
          if (_jadwal.pegawai.isEmpty)
            Text(
              'Belum ada pegawai tercatat.',
              style: theme.textTheme.bodySmall,
            ),
          ..._jadwal.pegawai.map(
            (pegawai) => Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Row(
                children: <Widget>[
                  Container(
                    width: 36,
                    height: 36,
                    alignment: Alignment.center,
                    decoration: BoxDecoration(
                      color: AppColors.violet600.withOpacity(0.10),
                      borderRadius: BorderRadius.circular(10),
                    ),
                    child: Text(
                      initialsOf(pegawai.nama),
                      style: theme.textTheme.labelMedium?.copyWith(
                        color: AppColors.violet600,
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(pegawai.nama, style: theme.textTheme.titleSmall),
                        Text(
                          <String>[
                            if (pegawai.jabatan != null) pegawai.jabatan!,
                            if (pegawai.bidang != null) pegawai.bidang!,
                          ].join(' · '),
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }
}
