import 'package:flutter/material.dart';

import '../theme/app_colors.dart';

/// Logo aplikasi: kotak gradien rose dengan ikon surat.
class AppLogo extends StatelessWidget {
  const AppLogo({
    super.key,
    this.title,
    this.subtitle,
    this.onDark = false,
    this.size = 46,
    this.showText = true,
  });

  final String? title;
  final String? subtitle;
  final bool onDark;
  final double size;
  final bool showText;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    final badge = Container(
      width: size,
      height: size,
      decoration: BoxDecoration(
        gradient: AppColors.roseGradient,
        borderRadius: BorderRadius.circular(size * 0.28),
        boxShadow: <BoxShadow>[
          BoxShadow(
            color: AppColors.rose600.withOpacity(0.35),
            blurRadius: 16,
            offset: const Offset(0, 6),
          ),
        ],
      ),
      child: Icon(
        Icons.mail_outline_rounded,
        color: Colors.white,
        size: size * 0.5,
      ),
    );

    if (!showText) {
      return badge;
    }

    final titleColor = onDark ? Colors.white : theme.colorScheme.onSurface;
    final subtitleColor =
        onDark ? AppColors.zinc400 : theme.colorScheme.onSurfaceVariant;

    return Row(
      mainAxisSize: MainAxisSize.min,
      children: <Widget>[
        badge,
        const SizedBox(width: 12),
        Flexible(
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Text(
                title ?? 'Agenda Surat',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.titleMedium?.copyWith(
                  color: titleColor,
                  fontWeight: FontWeight.w800,
                ),
              ),
              if (subtitle != null)
                Padding(
                  padding: const EdgeInsets.only(top: 2),
                  child: Text(
                    subtitle!.toUpperCase(),
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.labelSmall?.copyWith(
                      color: subtitleColor,
                      letterSpacing: 1.4,
                    ),
                  ),
                ),
            ],
          ),
        ),
      ],
    );
  }
}
