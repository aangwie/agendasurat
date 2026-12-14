import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../models/agenda.dart';

/// Kartu satu agenda kegiatan / peminjaman.
class AgendaTile extends StatelessWidget {
  const AgendaTile({
    super.key,
    required this.agenda,
    this.onTap,
    this.onApprove,
    this.onReject,
    this.onReturn,
    this.onCancelReturn,
    this.onDelete,
  });

  final Agenda agenda;
  final VoidCallback? onTap;
  final VoidCallback? onApprove;
  final VoidCallback? onReject;
  final VoidCallback? onReturn;
  final VoidCallback? onCancelReturn;
  final VoidCallback? onDelete;

  bool get _hasMenu =>
      onApprove != null ||
      onReject != null ||
      onReturn != null ||
      onCancelReturn != null ||
      onTap != null ||
      onDelete != null;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final date = agenda.date;
    final accent = agenda.isKendaraan ? AppColors.navy900 : AppColors.rose600;

    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.all(14),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Container(
            width: 52,
            padding: const EdgeInsets.symmetric(vertical: 8),
            decoration: BoxDecoration(
              color: accent.withOpacity(0.08),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(color: accent.withOpacity(0.18)),
            ),
            child: Column(
              children: <Widget>[
                Text(
                  date == null ? '—' : '${date.day}',
                  style: theme.textTheme.headlineSmall?.copyWith(
                    fontSize: 22,
                    height: 1.0,
                    color: accent,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  date == null
                      ? ''
                      : formatBulanSingkat(date.month).toUpperCase(),
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: accent,
                    letterSpacing: 0.8,
                  ),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        agenda.participants,
                        maxLines: 2,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.titleSmall,
                      ),
                    ),
                    if (_hasMenu) _menu(context, theme),
                  ],
                ),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: <Widget>[
                    StatusBadge(
                      label: agenda.jenisLabel,
                      color: accent,
                      dense: true,
                    ),
                    if (agenda.statusLabel != null)
                      StatusBadge(
                        label: agenda.statusLabel!,
                        color: agenda.isDipinjam
                            ? AppColors.amber600
                            : AppColors.emerald600,
                        dense: true,
                      ),
                    if (agenda.isPending)
                      const StatusBadge(
                        label: 'Menunggu persetujuan',
                        color: AppColors.amber600,
                        icon: Icons.hourglass_top_rounded,
                        dense: true,
                      ),
                    if (agenda.isRejected)
                      StatusBadge(
                        label: agenda.approvalLabel ?? 'Ditolak',
                        color: AppColors.rose600,
                        icon: Icons.cancel_outlined,
                        dense: true,
                      ),
                    Text(
                      agenda.jamRange,
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
                const SizedBox(height: 6),
                Row(
                  children: <Widget>[
                    Icon(
                      Icons.place_outlined,
                      size: 14,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 4),
                    Expanded(
                      child: Text(
                        agenda.tempatLabel,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
                if (agenda.isKendaraan &&
                    agenda.tanggalKembaliLabel != null) ...<Widget>[
                  const SizedBox(height: 4),
                  Row(
                    children: <Widget>[
                      const Icon(
                        Icons.assignment_return_outlined,
                        size: 14,
                        color: AppColors.emerald600,
                      ),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          'Kembali: ${agenda.tanggalKembaliLabel}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: AppColors.emerald600,
                            fontWeight: FontWeight.w600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
                if (agenda.isPending &&
                    agenda.requesterName != null) ...<Widget>[
                  const SizedBox(height: 4),
                  Row(
                    children: <Widget>[
                      Icon(
                        Icons.person_outline_rounded,
                        size: 14,
                        color: theme.colorScheme.onSurfaceVariant,
                      ),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          'Diajukan: ${agenda.requesterName}',
                          maxLines: 1,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall,
                        ),
                      ),
                    ],
                  ),
                ],
                if (agenda.isRejected &&
                    (agenda.reviewNote ?? '').trim().isNotEmpty) ...<Widget>[
                  const SizedBox(height: 4),
                  Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      const Icon(
                        Icons.info_outline_rounded,
                        size: 14,
                        color: AppColors.rose600,
                      ),
                      const SizedBox(width: 4),
                      Expanded(
                        child: Text(
                          'Alasan: ${agenda.reviewNote}',
                          maxLines: 2,
                          overflow: TextOverflow.ellipsis,
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: AppColors.rose600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ],
                const SizedBox(height: 4),
                Row(
                  children: <Widget>[
                    Icon(
                      Icons.person_outline_rounded,
                      size: 14,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 4),
                    Expanded(
                      child: Text(
                        agenda.personInCharge,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall,
                      ),
                    ),
                    Text(
                      '${agenda.jumlahPesertaLabel} peserta',
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
              ],
            ),
          ),
        ],
      ),
    );
  }

  Widget _menu(BuildContext context, ThemeData theme) {
    return PopupMenuButton<String>(
      tooltip: 'Aksi agenda',
      icon: Icon(
        Icons.more_vert_rounded,
        size: 20,
        color: theme.colorScheme.onSurfaceVariant,
      ),
      onSelected: (value) {
        switch (value) {
          case 'approve':
            onApprove?.call();
            break;
          case 'reject':
            onReject?.call();
            break;
          case 'return':
            onReturn?.call();
            break;
          case 'cancel-return':
            onCancelReturn?.call();
            break;
          case 'edit':
            onTap?.call();
            break;
          case 'delete':
            onDelete?.call();
            break;
        }
      },
      itemBuilder: (context) => <PopupMenuEntry<String>>[
        if (onApprove != null)
          const PopupMenuItem<String>(
            value: 'approve',
            child: _MenuRow(
              icon: Icons.check_circle_outline_rounded,
              label: 'Setujui',
              color: AppColors.emerald600,
            ),
          ),
        if (onReject != null)
          const PopupMenuItem<String>(
            value: 'reject',
            child: _MenuRow(
              icon: Icons.cancel_outlined,
              label: 'Tolak',
              color: AppColors.rose600,
            ),
          ),
        if (onReturn != null)
          const PopupMenuItem<String>(
            value: 'return',
            child: _MenuRow(
              icon: Icons.assignment_return_outlined,
              label: 'Tandai tersedia',
              color: AppColors.navy900,
            ),
          ),
        if (onCancelReturn != null)
          const PopupMenuItem<String>(
            value: 'cancel-return',
            child: _MenuRow(
              icon: Icons.undo_rounded,
              label: 'Batalkan konfirmasi kembali',
              color: AppColors.amber600,
            ),
          ),
        if (onTap != null)
          PopupMenuItem<String>(
            value: 'edit',
            child: _MenuRow(
              icon: Icons.edit_outlined,
              label: 'Ubah',
              color: theme.colorScheme.onSurfaceVariant,
            ),
          ),
        if (onDelete != null)
          const PopupMenuItem<String>(
            value: 'delete',
            child: _MenuRow(
              icon: Icons.delete_outline_rounded,
              label: 'Hapus',
              color: AppColors.rose600,
            ),
          ),
      ],
    );
  }
}

class _MenuRow extends StatelessWidget {
  const _MenuRow({
    required this.icon,
    required this.label,
    required this.color,
  });

  final IconData icon;
  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) {
    return Row(
      children: <Widget>[
        Icon(icon, size: 18, color: color),
        const SizedBox(width: 10),
        Text(label),
      ],
    );
  }
}
