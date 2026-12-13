import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/letter_number_request.dart';
import '../../models/numbered_letter.dart';
import 'letter_number_request_form_screen.dart';
import 'numbered_letter_form_screen.dart';

/// Antrean permintaan nomor (administrator) atau riwayat permintaan akun.
class LetterNumberRequestsScreen extends StatefulWidget {
  const LetterNumberRequestsScreen({super.key, required this.module});

  final LetterModule module;

  @override
  State<LetterNumberRequestsScreen> createState() =>
      _LetterNumberRequestsScreenState();
}

class _LetterNumberRequestsScreenState extends State<LetterNumberRequestsScreen> {
  LetterNumberRequestList _requests = LetterNumberRequestList.empty;
  bool _loading = true;
  String? _error;

  bool get _isAdmin => AppScope.of(context).session.user?.isAdmin ?? false;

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
    if (mounted) {
      setState(() {
        _loading = true;
        _error = null;
      });
    }

    try {
      final result =
          await AppScope.of(context).letterRequests.fetch(widget.module);

      if (!mounted) {
        return;
      }

      setState(() {
        _requests = result;
        _loading = false;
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

  Future<void> _create() async {
    final created = await Navigator.of(context).push<LetterNumberRequest>(
      MaterialPageRoute<LetterNumberRequest>(
        builder: (_) => LetterNumberRequestFormScreen(module: widget.module),
      ),
    );

    if (created != null) {
      await _load();
    }
  }

  Future<void> _edit(LetterNumberRequest request) async {
    final updated = await Navigator.of(context).push<LetterNumberRequest>(
      MaterialPageRoute<LetterNumberRequest>(
        builder: (_) => LetterNumberRequestFormScreen(
          module: widget.module,
          request: request,
        ),
      ),
    );

    if (updated != null) {
      await _load();
    }
  }

  Future<void> _respond(LetterNumberRequest request) async {
    final saved = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => NumberedLetterFormScreen(
          module: widget.module,
          responseRequest: request,
        ),
      ),
    );

    if (saved == true) {
      await _load();
    }
  }

  Future<void> _remove(LetterNumberRequest request, {required bool cancel}) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(cancel ? 'Batalkan permintaan?' : 'Hapus permintaan?'),
        content: Text(
          cancel
              ? 'Permintaan nomor ${request.letterPrefix} dari '
                  '${request.bidangName} akan dibatalkan dan dihapus dari '
                  'daftar permintaan pemohon.'
              : 'Permintaan nomor ${request.letterPrefix} '
                  '(${request.subject}) akan dihapus permanen.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Tidak'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: Text(cancel ? 'Ya, batalkan' : 'Ya, hapus'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context)
          .letterRequests
          .remove(request.id);

      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load();
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _openAttachment(LetterNumberRequest request) async {
    final url = request.attachmentUrl;

    if (url == null || url.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Lampiran tidak tersedia.')),
      );

      return;
    }

    final uri = Uri.tryParse(url);

    if (uri == null) {
      return;
    }

    final opened = await launchUrl(uri, mode: LaunchMode.externalApplication);

    if (!opened && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Lampiran tidak dapat dibuka.')),
      );
    }
  }

  Widget _attachmentBadge(ThemeData theme, LetterNumberRequest request) {
    final isPdf = (request.attachmentName ?? '').toLowerCase().endsWith('.pdf');

    return InkWell(
      onTap: () => _openAttachment(request),
      borderRadius: BorderRadius.circular(8),
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 4),
        child: Row(
          mainAxisSize: MainAxisSize.min,
          children: <Widget>[
            Icon(
              isPdf ? Icons.picture_as_pdf_outlined : Icons.image_outlined,
              size: 15,
              color: AppColors.sky600,
            ),
            const SizedBox(width: 4),
            Flexible(
              child: Text(
                request.attachmentName ?? 'Lampiran',
                maxLines: 1,
                overflow: TextOverflow.ellipsis,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: AppColors.sky600,
                  fontWeight: FontWeight.w600,
                  decoration: TextDecoration.underline,
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final title = _isAdmin
        ? 'Permintaan Nomor ${widget.module.title}'
        : 'Permintaan Nomor Saya';

    return Scaffold(
      appBar: AppBar(
        title: Text(title),
        actions: <Widget>[
          IconButton(
            tooltip: 'Segarkan',
            onPressed: _load,
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: SafeArea(child: _buildBody()),
      floatingActionButton: _isAdmin
          ? null
          : FloatingActionButton.extended(
              onPressed: _create,
              icon: const Icon(Icons.send_rounded),
              label: const Text('Request Nomor'),
            ),
    );
  }

  Widget _buildBody() {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null && _requests.items.isEmpty) {
      return ErrorView(message: _error!, onRetry: _load);
    }

    if (_requests.items.isEmpty) {
      return RefreshIndicator(
        onRefresh: _load,
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: <Widget>[
            const SizedBox(height: 50),
            EmptyState(
              title: _isAdmin
                  ? 'Tidak ada permintaan menunggu'
                  : 'Belum ada permintaan nomor',
              message: _isAdmin
                  ? 'Permintaan nomor ${widget.module.title.toLowerCase()} '
                      'dari bidang akan tampil di sini.'
                  : 'Klik tombol Request Nomor untuk meminta nomor '
                      '${widget.module.title.toLowerCase()} kepada administrator.',
              icon: Icons.notifications_none_rounded,
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: _load,
      child: ListView.separated(
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 100),
        itemCount: _requests.items.length + 1,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          if (index == 0) {
            return _summaryCard();
          }

          final request = _requests.items[index - 1];

          return _isAdmin
              ? _adminTile(request)
              : _ownerTile(request);
        },
      ),
    );
  }

  Widget _summaryCard() {
    final theme = Theme.of(context);

    return AppCard(
      color: AppColors.amber500.withOpacity(0.08),
      borderColor: AppColors.amber500.withOpacity(0.35),
      child: Row(
        children: <Widget>[
          Icon(Icons.notifications_active_rounded, color: AppColors.amber600),
          const SizedBox(width: 10),
          Expanded(
            child: Text(
              _isAdmin
                  ? '${_requests.items.length} permintaan menunggu nomor. '
                      'Tanggapi untuk membuka formulir tambah '
                      '${widget.module.title.toLowerCase()}.'
                  : '${_requests.items.length} permintaan tercatat. '
                      'Permintaan yang masih menunggu dapat diedit atau dihapus.',
              style: theme.textTheme.bodySmall,
            ),
          ),
        ],
      ),
    );
  }

  Widget _adminTile(LetterNumberRequest request) {
    final theme = Theme.of(context);

    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: Text(
                  request.letterPrefix,
                  style: theme.textTheme.titleSmall?.copyWith(
                    color: AppColors.rose600,
                    fontWeight: FontWeight.w800,
                    fontFeatures: const <FontFeature>[
                      FontFeature.tabularFigures(),
                    ],
                  ),
                ),
              ),
              StatusBadge(
                label: request.letterDateLabel,
                color: AppColors.zinc500,
                dense: true,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Text(
            request.subject,
            style: theme.textTheme.bodyMedium,
            maxLines: 3,
            overflow: TextOverflow.ellipsis,
          ),
          if (request.hasAttachment) ...<Widget>[
            const SizedBox(height: 4),
            _attachmentBadge(theme, request),
          ],
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Icon(
                Icons.apartment_rounded,
                size: 14,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 4),
              Expanded(
                child: Text(
                  request.bidangName,
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodySmall,
                ),
              ),
              if (request.kodeBidang != null)
                StatusBadge(
                  label: request.kodeBidang!,
                  color: AppColors.zinc700,
                  dense: true,
                ),
            ],
          ),
          const SizedBox(height: 10),
          Text(
            'Diminta ${request.requestedAtLabel}',
            style: theme.textTheme.bodySmall,
          ),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Expanded(
                child: FilledButton.icon(
                  onPressed: () => _respond(request),
                  icon: const Icon(Icons.check_circle_outline_rounded, size: 18),
                  label: const Text('Tanggapi'),
                ),
              ),
              const SizedBox(width: 8),
              OutlinedButton.icon(
                onPressed: () => _remove(request, cancel: true),
                icon: const Icon(Icons.close_rounded, size: 18),
                label: const Text('Batalkan'),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _ownerTile(LetterNumberRequest request) {
    final theme = Theme.of(context);
    final color = switch (request.status) {
      'fulfilled' => AppColors.emerald600,
      'rejected' => AppColors.rose600,
      _ => AppColors.amber600,
    };

    return AppCard(
      padding: const EdgeInsets.all(14),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: <Widget>[
              Expanded(
                child: Text(
                  request.subject,
                  style: theme.textTheme.titleSmall,
                ),
              ),
              const SizedBox(width: 8),
              StatusBadge(
                label: request.statusLabel,
                color: color,
                dense: true,
              ),
            ],
          ),
          const SizedBox(height: 6),
          Wrap(
            spacing: 8,
            runSpacing: 4,
            crossAxisAlignment: WrapCrossAlignment.center,
            children: <Widget>[
              Text(
                request.letterPrefix,
                style: theme.textTheme.bodySmall?.copyWith(
                  color: AppColors.rose600,
                  fontWeight: FontWeight.w700,
                ),
              ),
              Text(
                request.letterDateLabel,
                style: theme.textTheme.bodySmall,
              ),
            ],
          ),
          if (request.hasAttachment) ...<Widget>[
            const SizedBox(height: 4),
            _attachmentBadge(theme, request),
          ],
          if (request.letterNumber != null) ...<Widget>[
            const SizedBox(height: 6),
            Row(
              children: <Widget>[
                Icon(
                  Icons.confirmation_number_outlined,
                  size: 14,
                  color: AppColors.emerald600,
                ),
                const SizedBox(width: 4),
                Expanded(
                  child: SelectableText(
                    request.letterNumber!,
                    style: theme.textTheme.bodySmall?.copyWith(
                      color: AppColors.emerald600,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                ),
              ],
            ),
          ],
          if (request.isPending) ...<Widget>[
            const SizedBox(height: 10),
            Row(
              children: <Widget>[
                const Spacer(),
                OutlinedButton.icon(
                  onPressed: () => _edit(request),
                  icon: const Icon(Icons.edit_outlined, size: 17),
                  label: const Text('Edit'),
                ),
                const SizedBox(width: 8),
                TextButton.icon(
                  onPressed: () => _remove(request, cancel: false),
                  icon: const Icon(Icons.delete_outline_rounded, size: 18),
                  label: const Text('Hapus'),
                  style: TextButton.styleFrom(
                    foregroundColor: theme.colorScheme.error,
                  ),
                ),
              ],
            ),
          ],
        ],
      ),
    );
  }
}
