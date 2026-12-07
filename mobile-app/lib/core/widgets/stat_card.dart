import 'package:flutter/material.dart';

import '../theme/app_colors.dart';
import '../utils/formatters.dart';
import 'app_card.dart';

/// Kartu ringkasan angka pada dashboard.
class StatCard extends StatelessWidget {
  const StatCard({
    super.key,
    required this.label,
    required this.value,
    required this.hint,
    required this.icon,
    this.delta,
    this.accent = 'rose',
  });

  final String label;
  final int value;
  final String hint;
  final IconData icon;
  final String? delta;
  final String accent;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final tint = AppColors.accent(accent);

    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(
                  color: tint.withOpacity(0.12),
                  borderRadius: BorderRadius.circular(11),
                ),
                child: Icon(icon, size: 19, color: tint),
              ),
              const Spacer(),
              if (delta != null && delta!.isNotEmpty)
                Text(
                  delta!,
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: AppColors.emerald600,
                    fontWeight: FontWeight.w800,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 12),
          Text(
            formatAngka(value),
            style: theme.textTheme.headlineSmall?.copyWith(
              fontSize: 24,
              height: 1.1,
            ),
          ),
          const SizedBox(height: 2),
          Text(
            label,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.titleSmall,
          ),
          Text(
            hint,
            maxLines: 1,
            overflow: TextOverflow.ellipsis,
            style: theme.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }
}
