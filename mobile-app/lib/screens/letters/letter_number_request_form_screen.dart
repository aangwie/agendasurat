import 'dart:io';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/formatters.dart';
import '../../core/utils/pickers.dart';
import '../../core/widgets/app_card.dart';
import '../../models/letter_number_request.dart';
import '../../models/numbered_letter.dart';

/// Formulir permintaan nomor surat keluar / surat tugas.
class LetterNumberRequestFormScreen extends StatefulWidget {
  const LetterNumberRequestFormScreen({
    super.key,
    required this.module,
    this.request,
  });

  final LetterModule module;
  final LetterNumberRequest? request;

  @override
  State<LetterNumberRequestFormScreen> createState() =>
      _LetterNumberRequestFormScreenState();
}

class _LetterNumberRequestFormScreenState
    extends State<LetterNumberRequestFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _prefixController;
  late final TextEditingController _subjectController;
  late DateTime _letterDate;

  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  final ImagePicker _imagePicker = ImagePicker();

  String? _attachmentPath;
  bool _removeExistingAttachment = false;
  bool _pickingAttachment = false;

  bool get _isEditing => widget.request != null;

  bool get _hasExistingAttachment =>
      !_removeExistingAttachment &&
      (widget.request?.attachmentName ?? '').trim().isNotEmpty;

  String get _attachmentFileName {
    if (_attachmentPath == null) {
      return widget.request?.attachmentName ?? 'Lampiran';
    }

    return _attachmentPath!.split(RegExp(r'[/\\]')).last;
  }

  @override
  void initState() {
    super.initState();

    final request = widget.request;

    _prefixController = TextEditingController(
      text: request?.letterPrefix ?? '',
    );
    _subjectController = TextEditingController(text: request?.subject ?? '');
    _letterDate = request?.letterDate ?? DateTime.now();
  }

  @override
  void dispose() {
    _prefixController.dispose();
    _subjectController.dispose();
    super.dispose();
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _letterDate,
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      helpText: 'Tanggal surat',
    );

    if (picked != null) {
      setState(() => _letterDate = picked);
    }
  }

  Future<void> _takePhoto() async {
    if (_pickingAttachment) {
      return;
    }

    setState(() => _pickingAttachment = true);

    try {
      final photo = await _imagePicker.pickImage(
        source: ImageSource.camera,
        imageQuality: 85,
        maxWidth: 2200,
      );

      if (photo != null && mounted) {
        await _useAttachment(photo.path);
      }
    } catch (error) {
      _showPickerError('Kamera tidak dapat dibuka: $error');
    } finally {
      if (mounted) {
        setState(() => _pickingAttachment = false);
      }
    }
  }

  Future<void> _pickAttachmentFile() async {
    if (_pickingAttachment) {
      return;
    }

    setState(() => _pickingAttachment = true);

    try {
      final path = await pickFilePath(
        extensions: <String>['jpg', 'jpeg', 'png', 'webp', 'pdf'],
        dialogTitle: 'Pilih lampiran surat (gambar/PDF)',
      );

      if (path != null && mounted) {
        await _useAttachment(path);
      }
    } finally {
      if (mounted) {
        setState(() => _pickingAttachment = false);
      }
    }
  }

  Future<void> _useAttachment(String path) async {
    final file = File(path);

    if (!file.existsSync()) {
      _showPickerError('Berkas lampiran tidak ditemukan.');

      return;
    }

    if (await file.length() > 10 * 1024 * 1024) {
      _showPickerError('Ukuran lampiran maksimal 10 MB.');

      return;
    }

    if (!mounted) {
      return;
    }

    setState(() {
      _attachmentPath = path;
      _removeExistingAttachment = false;
    });
  }

  void _removeAttachment() {
    setState(() {
      if (_attachmentPath != null) {
        _attachmentPath = null;
      } else {
        _removeExistingAttachment = true;
      }
    });
  }

  void _showPickerError(String message) {
    if (!mounted) {
      return;
    }

    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message)),
    );
  }

  Future<void> _openExistingAttachment() async {
    final url = widget.request?.attachmentUrl;

    if (url == null || url.isEmpty) {
      return;
    }

    final uri = Uri.tryParse(url);

    if (uri == null) {
      return;
    }

    final opened = await launchUrl(uri, mode: LaunchMode.externalApplication);

    if (!opened) {
      _showPickerError('Lampiran tidak dapat dibuka.');
    }
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final repository = AppScope.of(context).letterRequests;

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    try {
      final request = _isEditing
          ? await repository.update(
              id: widget.request!.id,
              letterPrefix: _prefixController.text,
              subject: _subjectController.text,
              letterDate: _letterDate,
              attachmentPath: _attachmentPath,
              removeAttachment:
                  _removeExistingAttachment && _attachmentPath == null,
            )
          : await repository.create(
              module: widget.module,
              letterPrefix: _prefixController.text,
              subject: _subjectController.text,
              letterDate: _letterDate,
              attachmentPath: _attachmentPath,
            );

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            _isEditing
                ? 'Permintaan nomor surat berhasil diperbarui.'
                : 'Permintaan nomor ${widget.module.title.toLowerCase()} '
                    'terkirim. Administrator akan menerbitkan nomornya.',
          ),
        ),
      );

      navigator.pop(request);
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }

      setState(() {
        _saving = false;
        _errors = error.errors;
        _error = error.isValidation ? null : error.message;
      });
    }
  }

  String? _firstError(String field) {
    final list = _errors[field];
    if (list == null || list.isEmpty) {
      return null;
    }
    return list.first;
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final user = AppScope.of(context).session.user;

    return Scaffold(
      appBar: AppBar(
        title: Text(
          _isEditing
              ? 'Edit Permintaan Nomor'
              : 'Request Nomor ${widget.module.title}',
        ),
      ),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
            children: <Widget>[
              if (_error != null) _errorBanner(theme),
              AppCard(
                color: theme.colorScheme.primary.withOpacity(0.04),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Icon(
                      Icons.info_outline_rounded,
                      size: 18,
                      color: theme.colorScheme.primary,
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        _isEditing
                            ? 'Perbarui nomor kode, uraian kegiatan, atau '
                                'tanggal surat selama nomor belum diterbitkan.'
                            : 'Nomor surat diterbitkan oleh administrator. '
                                'Anda akan menerima notifikasi WhatsApp setelah '
                                'nomornya terbit.',
                        style: theme.textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    _textField(
                      controller: _prefixController,
                      label: 'Nomor Kode',
                      field: 'letter_prefix',
                      hint: 'Contoh: 800.1.11.1 atau 400.3.5',
                      icon: Icons.folder_outlined,
                      validator: (value) {
                        final text = value?.trim() ?? '';

                        if (text.isEmpty) {
                          return 'Nomor kode surat wajib diisi.';
                        }

                        if (!RegExp(r'^[A-Za-z0-9][A-Za-z0-9.\-]*$')
                            .hasMatch(text)) {
                          return 'Hanya huruf, angka, titik, dan tanda hubung.';
                        }

                        return null;
                      },
                    ),
                    _textField(
                      controller: _subjectController,
                      label: 'Uraian Kegiatan',
                      field: 'subject',
                      hint: 'Ringkasan kegiatan surat',
                      icon: Icons.subject_rounded,
                      maxLines: 3,
                      validator: (value) {
                        if (value == null || value.trim().isEmpty) {
                          return 'Uraian kegiatan wajib diisi.';
                        }
                        return null;
                      },
                    ),
                    _dateField(theme),
                    _attachmentField(theme),
                    const SizedBox(height: 4),
                    Text('Bidang', style: theme.textTheme.labelMedium),
                    const SizedBox(height: 6),
                    Container(
                      padding: const EdgeInsets.symmetric(
                        horizontal: 12,
                        vertical: 10,
                      ),
                      decoration: BoxDecoration(
                        color: theme.colorScheme.surfaceContainerHighest
                            .withOpacity(0.5),
                        borderRadius: BorderRadius.circular(12),
                        border: Border.all(
                          color: theme.colorScheme.outlineVariant,
                        ),
                      ),
                      child: Row(
                        children: <Widget>[
                          Expanded(
                            child: Text(
                              user?.bidangLabel ?? '—',
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                              style: theme.textTheme.bodyMedium,
                            ),
                          ),
                          const SizedBox(width: 8),
                          Container(
                            padding: const EdgeInsets.symmetric(
                              horizontal: 8,
                              vertical: 3,
                            ),
                            decoration: BoxDecoration(
                              color: theme.colorScheme.onSurface,
                              borderRadius: BorderRadius.circular(6),
                            ),
                            child: Text(
                              user?.kodeBidang ?? '—',
                              style: theme.textTheme.labelSmall?.copyWith(
                                color: theme.colorScheme.surface,
                                fontWeight: FontWeight.w700,
                              ),
                            ),
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
      bottomNavigationBar: SafeArea(
        minimum: const EdgeInsets.fromLTRB(16, 0, 16, 16),
        child: FilledButton.icon(
          onPressed: _saving ? null : _submit,
          icon: _saving
              ? const SizedBox(
                  width: 18,
                  height: 18,
                  child: CircularProgressIndicator(
                    strokeWidth: 2,
                    color: Colors.white,
                  ),
                )
              : Icon(
                  _isEditing ? Icons.save_rounded : Icons.send_rounded,
                  size: 20,
                ),
          label: Text(
            _saving
                ? 'Menyimpan…'
                : _isEditing
                    ? 'Simpan Perubahan'
                    : 'Kirim Permintaan',
          ),
        ),
      ),
    );
  }

  Widget _errorBanner(ThemeData theme) {
    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: theme.colorScheme.error.withOpacity(0.08),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: theme.colorScheme.error.withOpacity(0.3)),
      ),
      child: Row(
        children: <Widget>[
          Icon(
            Icons.error_outline_rounded,
            size: 18,
            color: theme.colorScheme.error,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              _error!,
              style: theme.textTheme.bodySmall?.copyWith(
                color: theme.colorScheme.error,
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _textField({
    required TextEditingController controller,
    required String label,
    required String field,
    required String? Function(String?) validator,
    String? hint,
    IconData? icon,
    int maxLines = 1,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        maxLines: maxLines,
        textCapitalization: TextCapitalization.sentences,
        decoration: InputDecoration(
          labelText: label,
          hintText: hint,
          prefixIcon: icon == null ? null : Icon(icon, size: 19),
          errorText: _firstError(field),
        ),
        validator: validator,
      ),
    );
  }

  Widget _dateField(ThemeData theme) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: _pickDate,
        borderRadius: BorderRadius.circular(14),
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: 'Tanggal Surat',
            prefixIcon: const Icon(Icons.event_rounded, size: 19),
            suffixIcon: const Icon(Icons.expand_more_rounded, size: 20),
            errorText: _firstError('letter_date'),
          ),
          child: Text(
            formatTanggal(_letterDate),
            style: theme.textTheme.bodyLarge,
          ),
        ),
      ),
    );
  }

  Widget _attachmentField(ThemeData theme) {
    final hasSelection = _attachmentPath != null;
    final showsExisting = !hasSelection && _hasExistingAttachment;

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text(
            'Lampiran Surat (opsional)',
            style: theme.textTheme.labelMedium,
          ),
          const SizedBox(height: 6),
          Row(
            children: <Widget>[
              Expanded(
                child: OutlinedButton.icon(
                  onPressed: _saving || _pickingAttachment ? null : _takePhoto,
                  icon: const Icon(Icons.photo_camera_outlined, size: 18),
                  label: const Text('Ambil Foto'),
                ),
              ),
              const SizedBox(width: 8),
              Expanded(
                child: OutlinedButton.icon(
                  onPressed:
                      _saving || _pickingAttachment ? null : _pickAttachmentFile,
                  icon: const Icon(Icons.attach_file_rounded, size: 18),
                  label: const Text('Pilih File'),
                ),
              ),
            ],
          ),
          if (hasSelection || showsExisting) ...<Widget>[
            const SizedBox(height: 8),
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 8),
              decoration: BoxDecoration(
                color: theme.colorScheme.surfaceContainerHighest
                    .withOpacity(0.45),
                borderRadius: BorderRadius.circular(12),
                border: Border.all(color: theme.colorScheme.outlineVariant),
              ),
              child: Row(
                children: <Widget>[
                  Icon(
                    _attachmentFileName.toLowerCase().endsWith('.pdf')
                        ? Icons.picture_as_pdf_outlined
                        : Icons.image_outlined,
                    size: 18,
                    color: theme.colorScheme.onSurfaceVariant,
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: Text(
                      showsExisting
                          ? 'Lampiran: ${_attachmentFileName}'
                          : 'Lampiran baru: ${_attachmentFileName}',
                      maxLines: 1,
                      overflow: TextOverflow.ellipsis,
                      style: theme.textTheme.bodySmall,
                    ),
                  ),
                  if (showsExisting)
                    IconButton(
                      tooltip: 'Buka lampiran',
                      visualDensity: VisualDensity.compact,
                      onPressed: _openExistingAttachment,
                      icon: const Icon(Icons.open_in_new_rounded, size: 18),
                    ),
                  IconButton(
                    tooltip: 'Hapus lampiran',
                    visualDensity: VisualDensity.compact,
                    onPressed: _saving ? null : _removeAttachment,
                    icon: Icon(
                      Icons.delete_outline_rounded,
                      size: 18,
                      color: theme.colorScheme.error,
                    ),
                  ),
                ],
              ),
            ),
          ],
          if (_pickingAttachment) ...<Widget>[
            const SizedBox(height: 6),
            Text(
              'Membuka pemilih berkas…',
              style: theme.textTheme.bodySmall,
            ),
          ] else if (!hasSelection && !showsExisting) ...<Widget>[
            const SizedBox(height: 6),
            Text(
              'Foto surat dari kamera atau pilih gambar/PDF dari penyimpanan.',
              style: theme.textTheme.bodySmall,
            ),
          ],
        ],
      ),
    );
  }
}
