import 'package:flutter/material.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/pickers.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/incoming_letter.dart';

/// Buka lembar disposisi untuk satu surat masuk.
///
/// Mengembalikan `true` bila data disposisi berubah (terkirim/dibatalkan).
Future<bool?> showDispositionSheet(
  BuildContext context, {
  required IncomingLetter letter,
}) {
  return showModalBottomSheet<bool>(
    context: context,
    isScrollControlled: true,
    builder: (_) => _DispositionSheet(letter: letter),
  );
}

class _DispositionSheet extends StatefulWidget {
  const _DispositionSheet({required this.letter});

  final IncomingLetter letter;

  @override
  State<_DispositionSheet> createState() => _DispositionSheetState();
}

class _DispositionSheetState extends State<_DispositionSheet> {
  DispositionData? _data;
  bool _loading = true;
  bool _sending = false;
  String? _error;
  final Set<String> _selected = <String>{};
  String? _attachmentPath;
  bool _changed = false;

  @override
  void initState() {
    super.initState();
    _load();
  }

  Future<void> _load() async {
    setState(() {
      _loading = true;
      _error = null;
    });

    try {
      final data =
          await AppScope.of(context).incoming.disposition(widget.letter.id);
      if (!mounted) {
        return;
      }
      setState(() {
        _data = data;
        _selected.clear();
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

  Future<void> _pickAttachment() async {
    final path = await pickFilePath(
      extensions: <String>['pdf', 'jpg', 'jpeg', 'png', 'webp'],
      dialogTitle: 'Pilih lampiran disposisi',
    );

    if (path != null) {
      setState(() => _attachmentPath = path);
    }
  }

  Future<void> _send() async {
    if (_selected.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Pilih minimal satu bidang tujuan.')),
      );
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    setState(() => _sending = true);

    try {
      final result = await AppScope.of(context).incoming.sendDisposition(
            widget.letter.id,
            bidangs: _selected.toList(),
            attachmentPath: _attachmentPath,
          );

      if (!mounted) {
        return;
      }

      _changed = true;
      setState(() {
        _sending = false;
        _attachmentPath = null;
      });

      await showDialog<void>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: Text(result.ok ? 'Disposisi terkirim' : 'Disposisi diproses'),
          content: Text(result.message),
          actions: <Widget>[
            TextButton(
              onPressed: () => Navigator.of(dialogContext).pop(),
              child: const Text('Tutup'),
            ),
          ],
        ),
      );

      if (!mounted) {
        return;
      }

      messenger.showSnackBar(SnackBar(content: Text(result.message)));
      await _load();
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _sending = false);
      messenger.showSnackBar(SnackBar(content: Text(error.message)));
    }
  }

  Future<void> _cancel(DispositionTarget target) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Batalkan disposisi?'),
        content: Text(
          'Disposisi ke ${target.label} akan dibatalkan dan bidang tersebut '
          'menerima pemberitahuan pembatalan.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Batalkan'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    setState(() => _sending = true);

    try {
      final message = await AppScope.of(context).incoming.cancelDisposition(
            widget.letter.id,
            kodeBidang: target.kodeBidang,
          );
      _changed = true;
      if (!mounted) {
        return;
      }
      setState(() => _sending = false);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load();
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() => _sending = false);
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return PopScope(
      canPop: false,
      onPopInvokedWithResult: (didPop, result) {
        if (!didPop) {
          Navigator.of(context).pop(_changed);
        }
      },
      child: Padding(
        padding: EdgeInsets.only(
          bottom: MediaQuery.of(context).viewInsets.bottom,
        ),
        child: SafeArea(
          child: SizedBox(
            height: MediaQuery.of(context).size.height * 0.88,
            child: Column(
              children: <Widget>[
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 14, 8, 6),
                  child: Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          'Disposisi Surat',
                          style: theme.textTheme.titleMedium,
                        ),
                      ),
                      IconButton(
                        tooltip: 'Tutup',
                        onPressed: () => Navigator.of(context).pop(_changed),
                        icon: const Icon(Icons.close_rounded),
                      ),
                    ],
                  ),
                ),
                Expanded(child: _buildBody(theme)),
                if (_data != null)
                  Padding(
                    padding: const EdgeInsets.fromLTRB(16, 6, 16, 12),
                    child: FilledButton.icon(
                      onPressed: _sending ? null : _send,
                      icon: _sending
                          ? const SizedBox(
                              width: 18,
                              height: 18,
                              child: CircularProgressIndicator(
                                strokeWidth: 2,
                                color: Colors.white,
                              ),
                            )
                          : const Icon(Icons.send_rounded, size: 18),
                      label: Text(
                        _sending
                            ? 'Memproses…'
                            : 'Kirim ke ${_selected.length} bidang',
                      ),
                    ),
                  ),
              ],
            ),
          ),
        ),
      ),
    );
  }

  Widget _buildBody(ThemeData theme) {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null) {
      return Center(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: <Widget>[
              Text(_error!, textAlign: TextAlign.center),
              const SizedBox(height: 12),
              OutlinedButton(
                onPressed: _load,
                child: const Text('Coba lagi'),
              ),
            ],
          ),
        ),
      );
    }

    final data = _data!;
    final targets = data.targets;

    return ListView(
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 12),
      children: <Widget>[
        Text(
          data.letterSubject ?? widget.letter.subject,
          style: theme.textTheme.titleSmall,
        ),
        const SizedBox(height: 4),
        Text(
          <String>[
            if (data.letterAgendaNumber != null)
              'Agenda ${data.letterAgendaNumber}',
            if (data.letterSender != null) data.letterSender!,
            if (data.receivedDateLabel != null)
              'diterima ${data.receivedDateLabel}',
          ].join(' · '),
          style: theme.textTheme.bodySmall,
        ),
        const SizedBox(height: 12),
        _attachmentCard(theme, data.attachment),
        const SizedBox(height: 12),
        Text('Bidang tujuan', style: theme.textTheme.titleSmall),
        const SizedBox(height: 4),
        if (targets.isEmpty)
          Text(
            'Belum ada bidang dengan nomor WhatsApp terdaftar.',
            style: theme.textTheme.bodySmall,
          ),
        ...targets.map((target) => _targetTile(theme, target)),
      ],
    );
  }

  Widget _attachmentCard(ThemeData theme, AttachmentInfo attachment) {
    return Container(
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: theme.colorScheme.surfaceContainerHighest.withOpacity(0.4),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Icon(
                attachment.available
                    ? Icons.attach_file_rounded
                    : Icons.attach_file_outlined,
                size: 18,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  attachment.available
                      ? (attachment.name ?? 'Lampiran surat')
                      : 'Belum ada lampiran tersimpan',
                  maxLines: 1,
                  overflow: TextOverflow.ellipsis,
                  style: theme.textTheme.bodySmall,
                ),
              ),
            ],
          ),
          const SizedBox(height: 8),
          Row(
            children: <Widget>[
              OutlinedButton.icon(
                onPressed: _sending ? null : _pickAttachment,
                icon: const Icon(Icons.upload_file_rounded, size: 18),
                label: Text(
                  _attachmentPath == null ? 'Ganti lampiran' : 'Ganti berkas',
                ),
              ),
              if (_attachmentPath != null) ...<Widget>[
                const SizedBox(width: 8),
                Expanded(
                  child: Text(
                    _attachmentPath!.split(RegExp(r'[\\/]')).last,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: theme.textTheme.bodySmall,
                  ),
                ),
              ],
            ],
          ),
        ],
      ),
    );
  }

  Widget _targetTile(ThemeData theme, DispositionTarget target) {
    final active = target.hasActiveDisposition;
    final color = target.lastStatus == 'sent'
        ? Colors.green
        : (target.lastStatus == 'failed'
            ? theme.colorScheme.error
            : theme.colorScheme.onSurfaceVariant);

    return CheckboxListTile(
      contentPadding: EdgeInsets.zero,
      value: _selected.contains(target.kodeBidang),
      controlAffinity: ListTileControlAffinity.leading,
      title: Text(target.label),
      subtitle: Text(
        <String>[
          'Kode ${target.kodeBidang}',
          if (!target.canReceive) 'tanpa nomor WhatsApp',
          if (active && target.lastStatusLabel != null)
            target.lastStatusLabel!,
          if (active && target.lastSentAt != null) target.lastSentAt!,
        ].join(' · '),
        style: theme.textTheme.bodySmall,
      ),
      secondary: active
          ? Row(
              mainAxisSize: MainAxisSize.min,
              children: <Widget>[
                StatusBadge(
                  label: target.lastStatusLabel ?? 'Aktif',
                  color: color,
                  dense: true,
                ),
                IconButton(
                  tooltip: 'Batalkan disposisi',
                  onPressed: _sending ? null : () => _cancel(target),
                  icon: const Icon(Icons.undo_rounded, size: 18),
                ),
              ],
            )
          : null,
      onChanged: (checked) {
        setState(() {
          if (checked == true) {
            _selected.add(target.kodeBidang);
          } else {
            _selected.remove(target.kodeBidang);
          }
        });
      },
    );
  }
}
