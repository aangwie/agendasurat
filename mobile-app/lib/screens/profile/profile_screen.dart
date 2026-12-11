import 'package:flutter/material.dart';

import '../../core/config/app_config.dart';
import '../../core/state/app_scope.dart';
import '../../core/state/session_controller.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_badge.dart';
import '../kode_wilayah/kode_wilayah_screen.dart';
import '../pegawai/pegawai_screen.dart';
import '../pengguna/pengguna_screen.dart';
import 'profile_instansi_form_screen.dart';

/// Profil akun, instansi, dan pengaturan sesi aplikasi.
class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key});

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  bool _refreshing = false;

  Future<void> _refreshProfile() async {
    setState(() => _refreshing = true);
    final messenger = ScaffoldMessenger.of(context);

    try {
      await AppScope.of(context).session.refreshProfile();
      messenger.showSnackBar(
        const SnackBar(content: Text('Profil berhasil disegarkan.')),
      );
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    } finally {
      if (mounted) {
        setState(() => _refreshing = false);
      }
    }
  }

  Future<void> _logout() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Keluar dari aplikasi?'),
        content: const Text(
          'Token akses pada perangkat ini akan dihapus. Anda dapat masuk '
          'kembali kapan saja.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Keluar'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    await AppScope.of(context).session.logout();
  }

  void _showAbout() {
    final session = AppScope.of(context).session;

    showDialog<void>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Tentang aplikasi'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text('${AppConfig.appName} ${AppConfig.appVersion}'),
            const SizedBox(height: 8),
            const Text(
              'Aplikasi Android untuk memantau surat, agenda, dan jadwal '
              'kegiatan. Seluruh data dibaca langsung dari server Laravel '
              'Agenda Surat.',
            ),
            const SizedBox(height: 12),
            Text(
              'Server: ${session.baseUrl}',
              style: Theme.of(dialogContext).textTheme.bodySmall,
            ),
          ],
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Tutup'),
          ),
        ],
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final session = AppScope.of(context).session;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Profil'),
        actions: <Widget>[
          IconButton(
            tooltip: 'Segarkan profil',
            onPressed: _refreshing ? null : _refreshProfile,
            icon: _refreshing
                ? const SizedBox(
                    width: 18,
                    height: 18,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  )
                : const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: SafeArea(
        child: ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
          children: <Widget>[
            _userCard(theme, session),
            const SizedBox(height: 16),
            _institutionCard(theme, session),
            const SizedBox(height: 16),
            _serverCard(theme, session.baseUrl),
            const SizedBox(height: 16),
            _dataCard(theme, session),
            const SizedBox(height: 16),
            _menuCard(theme),
            const SizedBox(height: 20),
            Center(
              child: Text(
                '${AppConfig.appName} ${AppConfig.appVersion}',
                style: theme.textTheme.labelSmall,
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _userCard(ThemeData theme, SessionController session) {
    final user = session.user;

    return AppCard(
      padding: const EdgeInsets.all(18),
      child: Row(
        children: <Widget>[
          Container(
            width: 58,
            height: 58,
            alignment: Alignment.center,
            decoration: const BoxDecoration(
              gradient: AppColors.roseGradient,
              shape: BoxShape.circle,
            ),
            child: Text(
              user?.initials ?? '?',
              style: theme.textTheme.titleLarge?.copyWith(
                color: Colors.white,
              ),
            ),
          ),
          const SizedBox(width: 14),
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Text(
                  user?.name ?? 'Pengguna',
                  maxLines: 2,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.titleMedium,
                ),
                const SizedBox(height: 2),
                Text(
                  user?.email ?? '—',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodySmall,
                ),
                const SizedBox(height: 8),
                Wrap(
                  spacing: 6,
                  runSpacing: 6,
                  children: <Widget>[
                    StatusBadge(
                      label: (user?.isAdmin ?? false)
                          ? 'Administrator'
                          : 'Pengguna',
                      color: (user?.isAdmin ?? false)
                          ? AppColors.rose600
                          : AppColors.zinc500,
                      dense: true,
                    ),
                    if (user?.kodeBidang != null)
                      StatusBadge(
                        label: user!.kodeBidang!,
                        color: AppColors.navy900,
                        dense: true,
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

  Widget _institutionCard(ThemeData theme, SessionController session) {
    final institution = session.institution;

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(title: 'Profil Instansi'),
          const SizedBox(height: 8),
          Text(
            institution?.name ?? 'Agenda Surat',
            style: theme.textTheme.titleSmall,
          ),
          const SizedBox(height: 2),
          Text(
            institution?.government ?? 'Pemerintah Daerah',
            style: theme.textTheme.bodySmall,
          ),
          if (institution?.address != null) ...<Widget>[
            const SizedBox(height: 10),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(
                  Icons.place_outlined,
                  size: 15,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    institution!.address!,
                    style: theme.textTheme.bodySmall,
                  ),
                ),
              ],
            ),
          ],
          if (institution?.website != null) ...<Widget>[
            const SizedBox(height: 6),
            Row(
              children: <Widget>[
                Icon(
                  Icons.language_rounded,
                  size: 15,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    institution!.website!,
                    style: theme.textTheme.bodySmall,
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }

  Widget _serverCard(ThemeData theme, String baseUrl) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(
            title: 'Koneksi Server',
            subtitle: 'Data dibaca langsung dari server Laravel',
          ),
          const SizedBox(height: 8),
          SelectableText(
            baseUrl,
            style: theme.textTheme.bodyMedium?.copyWith(
              fontWeight: FontWeight.w600,
            ),
          ),
          const SizedBox(height: 12),
          OutlinedButton.icon(
            onPressed: _refreshing ? null : _refreshProfile,
            icon: const Icon(Icons.sync_rounded, size: 18),
            label: const Text('Sinkronkan profil'),
          ),
        ],
      ),
    );
  }

  Widget _dataCard(ThemeData theme, SessionController session) {
    final isAdmin = session.user?.isAdmin ?? false;

    return AppCard(
      padding: EdgeInsets.zero,
      child: Column(
        children: <Widget>[
          if (isAdmin) ...<Widget>[
            ListTile(
              leading: const Icon(Icons.groups_outlined),
              title: const Text('Pegawai'),
              subtitle: const Text('Data pegawai peserta jadwal'),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () => _open(const PegawaiScreen()),
            ),
            const Divider(height: 1),
            ListTile(
              leading: const Icon(Icons.manage_accounts_outlined),
              title: const Text('Pengguna'),
              subtitle: const Text('Akun bidang & administrator'),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () => _open(const PenggunaScreen()),
            ),
            const Divider(height: 1),
            ListTile(
              leading: const Icon(Icons.badge_outlined),
              title: const Text('Profil Instansi'),
              subtitle: const Text('Kop surat, logo, dan kontak'),
              trailing: const Icon(Icons.chevron_right_rounded),
              onTap: () => _open(const ProfileInstansiFormScreen()),
            ),
            const Divider(height: 1),
          ],
          ListTile(
            leading: const Icon(Icons.map_outlined),
            title: const Text('Kode Wilayah'),
            subtitle: const Text('Kode wilayah kearsipan'),
            trailing: const Icon(Icons.chevron_right_rounded),
            onTap: () => _open(const KodeWilayahScreen()),
          ),
        ],
      ),
    );
  }

  void _open(Widget screen) {
    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => screen),
    );
  }

  Widget _menuCard(ThemeData theme) {
    return AppCard(
      padding: EdgeInsets.zero,
      child: Column(
        children: <Widget>[
          ListTile(
            leading: const Icon(Icons.info_outline_rounded),
            title: const Text('Tentang aplikasi'),
            trailing: const Icon(Icons.chevron_right_rounded),
            onTap: _showAbout,
          ),
          const Divider(height: 1),
          ListTile(
            leading: Icon(
              Icons.logout_rounded,
              color: theme.colorScheme.error,
            ),
            title: Text(
              'Keluar',
              style: TextStyle(color: theme.colorScheme.error),
            ),
            onTap: _logout,
          ),
        ],
      ),
    );
  }
}
