import 'package:flutter/material.dart';

import '../../../core/theme/app_colors.dart';
import '../../../core/widgets/app_card.dart';
import '../../../core/widgets/status_badge.dart';
import '../../../models/incoming_letter.dart';

/// Kartu ringkas satu surat masuk pada daftar.
class IncomingLetterTile extends StatelessWidget {
  const IncomingLetterTile({
    super.key,
    required this.letter,
    this.onTap,
  });

  final IncomingLetter letter;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      onTap: onTap,
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Container(
                padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
                decoration: BoxDecoration(
                  gradient: AppColors.roseGradient,
                  borderRadius: BorderRadius.circular(8),
                ),
                child: Text(
                  'No. ${letter.agendaNumber}',
                  style: theme.textTheme.labelSmall?.copyWith(
                    color: Colors.white,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Text(
                  letter.subject,
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleSmall,
                ),
              ),
              if (letter.hasAttachment)
                Padding(
                  padding: const EdgeInsets.only(left: 6, top: 1),
                  child: Icon(
                    Icons.attach_file_rounded,
                    size: 16,
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: <Widget>[
              Icon(
                Icons.account_balance_outlined,
                size: 14,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 5),
              Expanded(
                child: Text(
                  letter.sender,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodySmall,
                ),
              ),
            ],
          ),
          if (letter.hasDispositions) ...<Widget>[
            const SizedBox(height: 8),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              crossAxisAlignment: WrapCrossAlignment.center,
              children: <Widget>[
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: <Widget>[
                    Icon(
                      Icons.forward_to_inbox_rounded,
                      size: 14,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 4),
                    Text(
                      'Disposisi:',
                      style: theme.textTheme.bodySmall,
                    ),
                  ],
                ),
                ...letter.dispositions.map((disposition) {
                  final color = switch (disposition.status) {
                    'sent' => AppColors.emerald600,
                    'failed' => AppColors.rose600,
                    'skipped' => AppColors.amber600,
                    _ => AppColors.zinc500,
                  };

                  return Tooltip(
                    message:
                        '${disposition.bidangName} — ${disposition.statusLabel} '
                        '(${disposition.kodeBidang})',
                    child: StatusBadge(
                      label: disposition.displayLabel,
                      color: color,
                      icon: Icons.share_rounded,
                      dense: true,
                    ),
                  );
                }),
              ],
            ),
          ],
          const SizedBox(height: 6),
          Row(
            children: <Widget>[
              Icon(
                Icons.event_rounded,
                size: 14,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 5),
              Text(
                letter.receivedDateLabel,
                style: theme.textTheme.bodySmall,
              ),
              const Spacer(),
              ...letter.sifatLabels.take(2).map(
                    (label) => Padding(
                      padding: const EdgeInsets.only(left: 4),
                      child: StatusBadge(
                        label: label,
                        color: AppColors.amber600,
                        dense: true,
                      ),
                    ),
                  ),
            ],
          ),
        ],
      ),
    );
  }
}
