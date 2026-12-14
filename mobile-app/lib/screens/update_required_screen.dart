import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/config/app_config.dart';
import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/app_logo.dart';
import '../../models/app_version.dart';

/// Layar pemblokir saat versi aplikasi sudah usang dan wajib diperbarui.
class UpdateRequiredScreen extends StatefulWidget {
  const UpdateRequiredScreen({super.key, required this.info});

  final AppVersionInfo info;

  @override
  State<UpdateRequiredScreen> createState() => _UpdateRequiredScreenState();
}

class _UpdateRequiredScreenState extends State<UpdateRequiredScreen> {
  bool _opening = false;

  Future<void> _openDownload(AppDownloadLink link) async {
    if (_opening) {
      return;
    }

    setState(() => _opening = true);

    final messenger = ScaffoldMessenger.of(context);

    try {
      final uri = Uri.tryParse(link.url);
      final launched = uri != null &&
          await launchUrl(uri, mode: LaunchMode.externalApplication);

      if (!launched) {
        messenger.showSnackBar(
          const SnackBar(content: Text('Tidak dapat membuka tautan unduhan.')),
        );
      }
    } catch (_) {
      messenger.showSnackBar(
        const SnackBar(content: Text('Tidak dapat membuka tautan unduhan.')),
      );
    } finally {
      if (mounted) {
        setState(() => _opening = false);
      }
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final info = widget.info;

    return PopScope(
      canPop: false,
      child: Scaffold(
        body: Container(
          decoration: const BoxDecoration(gradient: AppColors.brandGradient),
          child: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(20),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 460),
                  child: Column(
                    mainAxisSize: MainAxisSize.min,
                    children: <Widget>[
                      const AppLogo(
                        onDark: true,
                        size: 64,
                        showText: false,
                      ),
                      const SizedBox(height: 18),
                      Text(
                        'Pembaruan Diperlukan',
                        textAlign: TextAlign.center,
                        style: theme.textTheme.headlineSmall?.copyWith(
                          color: Colors.white,
                          fontWeight: FontWeight.w800,
                        ),
                      ),
                      const SizedBox(height: 8),
                      Text(
                        'Versi aplikasi Anda (v${AppConfig.appVersion}) sudah '
                        'tidak didukung. Perbarui ke versi ${info.version} '
                        'untuk melanjutkan.',
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: Colors.white.withOpacity(0.8),
                        ),
                      ),
                      const SizedBox(height: 20),
                      AppCard(
                        padding: const EdgeInsets.all(18),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.stretch,
                          children: <Widget>[
                            Text(
                              info.message,
                              textAlign: TextAlign.center,
                              style: theme.textTheme.bodyMedium,
                            ),
                            const SizedBox(height: 16),
                            if (info.downloads.isEmpty)
                              Text(
                                'Tautan unduhan belum tersedia. Hubungi '
                                'administrator.',
                                textAlign: TextAlign.center,
                                style: theme.textTheme.bodySmall,
                              )
                            else
                              ...info.downloads.map(
                                (link) => Padding(
                                  padding: const EdgeInsets.only(bottom: 10),
                                  child: FilledButton.icon(
                                    onPressed: _opening
                                        ? null
                                        : () => _openDownload(link),
                                    icon: const Icon(
                                      Icons.download_rounded,
                                      size: 20,
                                    ),
                                    label: Text(
                                      'Unduh untuk ${link.label}',
                                    ),
                                  ),
                                ),
                              ),
                            const SizedBox(height: 4),
                            OutlinedButton.icon(
                              onPressed: _opening
                                  ? null
                                  : () =>
                                      AppScope.of(context).version.check(),
                              icon: const Icon(
                                Icons.refresh_rounded,
                                size: 18,
                              ),
                              label: const Text('Periksa ulang versi'),
                            ),
                          ],
                        ),
                      ),
                      const SizedBox(height: 14),
                      Text(
                        'Semua fitur dinonaktifkan sampai aplikasi diperbarui.',
                        textAlign: TextAlign.center,
                        style: theme.textTheme.bodySmall?.copyWith(
                          color: Colors.white.withOpacity(0.65),
                        ),
                      ),
                    ],
                  ),
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
