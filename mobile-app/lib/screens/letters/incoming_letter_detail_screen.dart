import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/pickers.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/incoming_letter.dart';
import 'disposition_sheet.dart';
import 'incoming_letter_form_screen.dart';

/// Rincian satu surat masuk beserta disposisi dan lampiran.
class IncomingLetterDetailScreen extends StatefulWidget {
  const IncomingLetterDetailScreen({super.key, required this.letter});

  final IncomingLetter letter;

  @override
  State<IncomingLetterDetailScreen> createState() =>
      _IncomingLetterDetailScreenState();
}

class _IncomingLetterDetailScreenState
    extends State<IncomingLetterDetailScreen> {
  IncomingLetter? _detail;
  bool _loading = true;
  bool _busy = false;
  String? _error;

  IncomingLetter get _letter => _detail ?? widget.letter;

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
      final letter = await AppScope.of(context).incoming.find(_letter.id);
      if (!mounted) {
        return;
      }
      setState(() {
        _detail = letter;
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

  Future<void> _openAttachment() async {
    final url = _letter.attachment.url;
    if (url == null) {
      return;
    }

    final absolute = AppScope.of(context).apiClient.absoluteUrl(url);
    final opened = await launchUrl(
      Uri.parse(absolute),
      mode: LaunchMode.externalApplication,
    );

    if (!opened && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Tautan lampiran tidak dapat dibuka.')),
      );
    }
  }

  Future<void> _edit() async {
    await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => IncomingLetterFormScreen(letter: _letter),
      ),
    );

    await _load();
  }

  Future<void> _confirmDelete() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus surat masuk?'),
        content: Text(
          'Surat "${_letter.subject}" akan dihapus beserta lampirannya.',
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
      final message = await AppScope.of(context).incoming.delete(_letter.id);
      navigator.pop();
      messenger.showSnackBar(SnackBar(content: Text(message)));
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final canManage = _letter.canManage;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Detail Surat Masuk'),
        actions: <Widget>[
          if (_letter.printUrl != null)
            IconButton(
              tooltip: 'Cetak lembar disposisi',
              onPressed: _openPrint,
              icon: const Icon(Icons.print_outlined),
            ),
          if (canManage)
            PopupMenuButton<String>(
              tooltip: 'Aksi surat',
              onSelected: (value) {
                if (value == 'edit') {
                  _edit();
                } else if (value == 'delete') {
                  _confirmDelete();
                }
              },
              itemBuilder: (context) => const <PopupMenuEntry<String>>[
                PopupMenuItem<String>(
                  value: 'edit',
                  child: Row(
                    children: <Widget>[
                      Icon(Icons.edit_outlined, size: 18),
                      SizedBox(width: 10),
                      Text('Ubah surat'),
                    ],
                  ),
                ),
                PopupMenuItem<String>(
                  value: 'delete',
                  child: Row(
                    children: <Widget>[
                      Icon(Icons.delete_outline_rounded, size: 18),
                      SizedBox(width: 10),
                      Text('Hapus surat'),
                    ],
                  ),
                ),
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
              if (_loading || _busy)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 12),
                  child: LinearProgressIndicator(),
                ),
              _headerCard(context),
              const SizedBox(height: 12),
              _infoCard(context),
              if (_letter.attachment.available || canManage) ...<Widget>[
                const SizedBox(height: 12),
                _attachmentCard(context),
              ],
              if (_letter.hasDispositions) ...<Widget>[
                const SizedBox(height: 12),
                _dispositionCard(context),
              ],
              if (canManage) ...<Widget>[
                const SizedBox(height: 12),
                _actionCard(context),
              ],
            ],
          ),
        ),
      ),
    );
  }

  Future<void> _openPrint() async {
    final url = _letter.printUrl;
    if (url == null) {
      return;
    }

    final absolute = AppScope.of(context).apiClient.absoluteUrl(url);
    final opened = await launchUrl(
      Uri.parse(absolute),
      mode: LaunchMode.externalApplication,
    );

    if (!opened && mounted) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Halaman cetak tidak dapat dibuka.')),
      );
    }
  }

  Future<void> _uploadAttachment() async {
    final path = await pickFilePath(
      extensions: <String>['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      dialogTitle: 'Pilih lampiran surat',
    );

    if (path == null || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    setState(() => _busy = true);

    try {
      await AppScope.of(context).incoming.uploadAttachment(_letter.id, path);
      if (!mounted) {
        return;
      }
      setState(() => _busy = false);
      messenger.showSnackBar(
        const SnackBar(content: Text('Lampiran surat berhasil diunggah.')),
      );
      await _load();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _busy = false);
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _removeAttachment() async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus lampiran?'),
        content: const Text(
          'Lampiran surat akan dihapus dari server dan tidak dapat dikembalikan.',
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

    setState(() => _busy = true);

    try {
      final message =
          await AppScope.of(context).incoming.removeAttachment(_letter.id);
      if (!mounted) {
        return;
      }
      setState(() => _busy = false);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _busy = false);
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _openDisposition() async {
    final changed = await showDispositionSheet(context, letter: _letter);

    if (changed == true && mounted) {
      await _load();
    }
  }

  Widget _actionCard(BuildContext context) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(
            title: 'Tindakan',
            subtitle: 'Disposisi & lembar cetak',
          ),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Expanded(
                child: FilledButton.icon(
                  onPressed: _busy ? null : _openDisposition,
                  icon: const Icon(Icons.forward_to_inbox_rounded, size: 18),
                  label: const Text('Disposisi'),
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _busy ? null : _openPrint,
                  icon: const Icon(Icons.print_outlined, size: 18),
                  label: const Text('Cetak'),
                ),
              ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _headerCard(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      padding: const EdgeInsets.all(16),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              StatusBadge(
                label: 'Agenda ${_letter.agendaNumber}',
                color: AppColors.rose600,
              ),
              const SizedBox(width: 6),
              StatusBadge(
                label: 'Tahun ${_letter.year}',
                color: AppColors.zinc500,
              ),
            ],
          ),
          const SizedBox(height: 12),
          Text(_letter.subject, style: theme.textTheme.titleLarge),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Icon(
                Icons.account_balance_outlined,
                size: 15,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 6),
              Expanded(
                child: Text(
                  _letter.sender,
                  style: theme.textTheme.bodyMedium,
                ),
              ),
            ],
          ),
          if (_letter.sifatLabels.isNotEmpty) ...<Widget>[
            const SizedBox(height: 12),
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: _letter.sifatLabels
                  .map(
                    (label) => StatusBadge(
                      label: label,
                      color: AppColors.amber600,
                    ),
                  )
                  .toList(),
            ),
          ],
        ],
      ),
    );
  }

  Widget _infoCard(BuildContext context) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(title: 'Informasi Surat'),
          const SizedBox(height: 6),
          InfoRow(
            label: 'Nomor agenda',
            value: _letter.agendaNumber,
            icon: Icons.tag_rounded,
          ),
          InfoRow(
            label: 'Nomor surat',
            value: _letter.letterNumber,
            icon: Icons.confirmation_number_outlined,
          ),
          InfoRow(
            label: 'Asal surat',
            value: _letter.sender,
            icon: Icons.apartment_rounded,
          ),
          InfoRow(
            label: 'Tanggal surat',
            value: _letter.letterDateLabel,
            icon: Icons.event_note_rounded,
          ),
          InfoRow(
            label: 'Diterima',
            value: _letter.receivedDateLabel,
            icon: Icons.move_to_inbox_rounded,
          ),
          if (_letter.createdAtLabel != null)
            InfoRow(
              label: 'Dicatat',
              value: _letter.createdAtLabel!,
              icon: Icons.schedule_rounded,
            ),
        ],
      ),
    );
  }

  Widget _attachmentCard(BuildContext context) {
    final theme = Theme.of(context);
    final attachment = _letter.attachment;
    final isImage = attachment.isImage;

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(
            title: 'Lampiran',
            subtitle: 'PDF atau gambar, maks. 10 MB',
          ),
          const SizedBox(height: 10),
          Row(
            children: <Widget>[
              Container(
                width: 40,
                height: 40,
                decoration: BoxDecoration(
                  color: AppColors.rose600.withOpacity(0.10),
                  borderRadius: BorderRadius.circular(10),
                ),
                child: Icon(
                  attachment.available
                      ? (isImage
                          ? Icons.image_outlined
                          : Icons.picture_as_pdf_outlined)
                      : Icons.attach_file_outlined,
                  color: AppColors.rose600,
                  size: 20,
                ),
              ),
              const SizedBox(width: 10),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text(
                      attachment.available
                          ? (attachment.name ?? 'Lampiran surat')
                          : 'Belum ada lampiran',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.titleSmall,
                    ),
                    if (attachment.available && attachment.sizeKb != null)
                      Text(
                        '${attachment.sizeKb} KB',
                        style: theme.textTheme.bodySmall,
                      ),
                  ],
                ),
              ),
            ],
          ),
          const SizedBox(height: 12),
          Wrap(
            spacing: 8,
            runSpacing: 8,
            children: <Widget>[
              if (attachment.available)
                OutlinedButton.icon(
                  onPressed: _openAttachment,
                  icon: const Icon(Icons.open_in_new_rounded, size: 18),
                  label: const Text('Buka'),
                ),
              if (_letter.canManage)
                OutlinedButton.icon(
                  onPressed: _busy ? null : _uploadAttachment,
                  icon: const Icon(Icons.upload_file_rounded, size: 18),
                  label: Text(
                    attachment.available ? 'Ganti' : 'Unggah',
                  ),
                ),
              if (_letter.canManage && attachment.available)
                TextButton.icon(
                  onPressed: _busy ? null : _removeAttachment,
                  icon: Icon(
                    Icons.delete_outline_rounded,
                    size: 18,
                    color: theme.colorScheme.error,
                  ),
                  label: Text(
                    'Hapus',
                    style: TextStyle(color: theme.colorScheme.error),
                  ),
                ),
            ],
          ),
        ],
      ),
    );
  }

  Widget _dispositionCard(BuildContext context) {
    final theme = Theme.of(context);

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(
            title: 'Disposisi',
            subtitle: 'Bidang penerima surat',
          ),
          const SizedBox(height: 8),
          ..._letter.dispositions.map((disposition) {
            final color = disposition.status == 'sent'
                ? AppColors.emerald600
                : (disposition.status == 'failed'
                    ? theme.colorScheme.error
                    : AppColors.zinc500);

            return Padding(
              padding: const EdgeInsets.symmetric(vertical: 6),
              child: Row(
                children: <Widget>[
                  Icon(
                    Icons.forward_to_inbox_rounded,
                    size: 16,
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: <Widget>[
                        Text(
                          disposition.displayLabel,
                          style: theme.textTheme.titleSmall,
                        ),
                        Text(
                          <String>[
                            if (disposition.displayLabel != disposition.bidangName)
                              disposition.bidangName,
                            disposition.kodeBidang,
                            if (disposition.sentAtLabel != null)
                              disposition.sentAtLabel!,
                          ].join(' · '),
                          style: theme.textTheme.bodySmall,
                        ),
                      ],
                    ),
                  ),
                  StatusBadge(
                    label: disposition.statusLabel,
                    color: color,
                    dense: true,
                  ),
                ],
              ),
            );
          }),
        ],
      ),
    );
  }
}

