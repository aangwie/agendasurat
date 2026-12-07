import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/utils/formatters.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../models/jadwal.dart';

/// Kartu satu jadwal kegiatan.
class JadwalTile extends StatelessWidget {
  const JadwalTile({
    super.key,
    required this.jadwal,
    this.onTap,
  });

  final JadwalKegiatan jadwal;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final date = jadwal.tanggal;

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
              color: AppColors.amber600.withOpacity(0.08),
              borderRadius: BorderRadius.circular(12),
              border: Border.all(
                color: AppColors.amber600.withOpacity(0.2),
              ),
            ),
            child: Column(
              children: <Widget>[
                Text(
                  date == null ? '—' : '${date.day}',
                  style: theme.textTheme.headlineSmall?.copyWith(
                    fontSize: 22,
                    height: 1.0,
                    color: AppColors.amber600,
                  ),
                ),
                const SizedBox(height: 2),
                Text(
                  date == null
                      ? ''
                      : formatBulanSingkat(date.month).toUpperCase(),
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: AppColors.amber600,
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
                Text(
                  jadwal.acara,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleSmall,
                ),
                const SizedBox(height: 6),
                Wrap(
                  spacing: 8,
                  runSpacing: 6,
                  crossAxisAlignment: WrapCrossAlignment.center,
                  children: <Widget>[
                    Row(
                      mainAxisSize: MainAxisSize.min,
                      children: <Widget>[
                        Icon(
                          Icons.schedule_rounded,
                          size: 13,
                          color: theme.colorScheme.onSurfaceVariant,
                        ),
                        const SizedBox(width: 3),
                        Text(jadwal.jamLabel, style: theme.textTheme.bodySmall),
                      ],
                    ),
                    StatusBadge(
                      label: '${jadwal.pegawaiCount} pegawai',
                      color: AppColors.violet600,
                      dense: true,
                      icon: Icons.groups_outlined,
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
                        jadwal.tempat,
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                        style: theme.textTheme.bodySmall,
                      ),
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
}
