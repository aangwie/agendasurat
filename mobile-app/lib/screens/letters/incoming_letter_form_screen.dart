import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../models/app_meta.dart';
import '../../models/incoming_letter.dart';

/// Formulir pencatatan / perubahan surat masuk.
class IncomingLetterFormScreen extends StatefulWidget {
  const IncomingLetterFormScreen({
    super.key,
    this.letter,
    this.suggestedAgendaNumber = '0',
    this.year,
  });

  final IncomingLetter? letter;

  /// Nomor agenda berikutnya dari server (nomor terakhir tahun berjalan + 1).
  final String suggestedAgendaNumber;

  /// Tahun agenda yang sedang dipilih pada daftar surat masuk.
  final int? year;

  @override
  State<IncomingLetterFormScreen> createState() =>
      _IncomingLetterFormScreenState();
}

class _IncomingLetterFormScreenState extends State<IncomingLetterFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _agendaController;
  late final TextEditingController _letterNumberController;
  late final TextEditingController _senderController;
  late final TextEditingController _subjectController;

  late DateTime _receivedDate;
  late DateTime _letterDate;
  late Set<String> _sifat;

  AppMeta _meta = AppMeta.empty;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;
  bool _saving = false;

  bool get _isEditing => widget.letter != null;

  @override
  void initState() {
    super.initState();

    final letter = widget.letter;
    final today = DateTime.now();

    _agendaController = TextEditingController(
      text: letter?.agendaNumber ?? widget.suggestedAgendaNumber,
    );
    _letterNumberController = TextEditingController(
      text: letter?.letterNumber ?? '',
    );
    _senderController = TextEditingController(text: letter?.sender ?? '');
    _subjectController = TextEditingController(text: letter?.subject ?? '');

    _receivedDate = letter?.receivedDate ?? today;
    _letterDate = letter?.letterDate ?? today;
    _sifat = <String>{};

    if (letter != null) {
      _sifat.addAll(_sifatValuesFromLabels(letter.sifatLabels));
    }

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _loadMeta();
        if (!_isEditing) {
          _refreshSuggestedAgendaNumber();
        }
      }
    });
  }

  @override
  void dispose() {
    _agendaController.dispose();
    _letterNumberController.dispose();
    _senderController.dispose();
    _subjectController.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    final meta = await AppScope.of(context).meta.fetch();
    if (!mounted) {
      return;
    }
    setState(() => _meta = meta);
  }

  /// Ambil ulang nomor agenda terbaru langsung dari server saat formulir
  /// dibuka, agar nomor yang tampil selalu nomor terakhir di database + 1.
  Future<void> _refreshSuggestedAgendaNumber() async {
    final initial = _agendaController.text;

    try {
      final page = await AppScope.of(context).incoming.fetch(
            year: widget.year ?? DateTime.now().year,
            page: 1,
            perPage: 1,
          );
      final suggested = page.filters.suggestedAgendaNumber;

      if (!mounted || suggested == initial) {
        return;
      }

      // Jangan menimpa nomor yang sudah diubah pengguna.
      if (_agendaController.text == initial) {
        _agendaController.text = suggested;
      }
    } catch (_) {
      // Nilai awal dari daftar surat tetap dipakai bila server tidak terjangkau.
    }
  }

  /// Label server ("Segera/Penting") dipetakan kembali ke nilai ("segera").
  Set<String> _sifatValuesFromLabels(List<String> labels) {
    const mapping = <String, String>{
      'Segera/Penting': 'segera',
      'Terbuka': 'terbuka',
      'Rahasia': 'rahasia',
    };

    return labels.map((label) => mapping[label]).whereType<String>().toSet();
  }

  Future<void> _pickDate({required bool received}) async {
    final initial = received ? _receivedDate : _letterDate;
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: DateTime(2000),
      lastDate: received ? DateTime.now() : DateTime(2100),
      helpText: received ? 'Tanggal diterima' : 'Tanggal surat',
    );

    if (picked == null) {
      return;
    }

    setState(() {
      if (received) {
        _receivedDate = picked;
      } else {
        _letterDate = picked;
      }
    });
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final services = AppScope.of(context);

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    final payload = <String, dynamic>{
      'agenda_number': _agendaController.text.trim(),
      'received_date': toApiDate(_receivedDate),
      'letter_date': toApiDate(_letterDate),
      'letter_number': _letterNumberController.text.trim(),
      'sender': _senderController.text.trim(),
      'subject': _subjectController.text.trim(),
      'sifat': _sifat.toList(),
    };

    try {
      final letter = _isEditing
          ? await services.incoming.update(widget.letter!.id, payload)
          : await services.incoming.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            _isEditing
                ? 'Surat masuk ${letter.agendaNumber} berhasil diperbarui.'
                : 'Surat masuk ${letter.agendaNumber} berhasil dicatat.',
          ),
        ),
      );
      navigator.pop(true);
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

    return Scaffold(
      appBar: AppBar(
        title: Text(
          _isEditing ? 'Ubah Surat Masuk' : 'Catat Surat Masuk',
        ),
      ),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
            children: <Widget>[
              if (_error != null)
                Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: theme.colorScheme.error.withOpacity(0.08),
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(
                      color: theme.colorScheme.error.withOpacity(0.3),
                    ),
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
                ),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    _textField(
                      controller: _agendaController,
                      label: 'Nomor agenda',
                      field: 'agenda_number',
                      hint: 'Otomatis: nomor terakhir + 1',
                      icon: Icons.tag_rounded,
                      keyboardType: TextInputType.number,
                      inputFormatters: <TextInputFormatter>[
                        FilteringTextInputFormatter.digitsOnly,
                      ],
                    ),
                    _dateField(
                      label: 'Tanggal diterima',
                      field: 'received_date',
                      date: _receivedDate,
                      onTap: () => _pickDate(received: true),
                    ),
                    _dateField(
                      label: 'Tanggal surat',
                      field: 'letter_date',
                      date: _letterDate,
                      onTap: () => _pickDate(received: false),
                    ),
                    _textField(
                      controller: _letterNumberController,
                      label: 'Nomor surat',
                      field: 'letter_number',
                      hint: '005/123/DISDIK/2026',
                      icon: Icons.confirmation_number_outlined,
                    ),
                    _textField(
                      controller: _senderController,
                      label: 'Asal surat',
                      field: 'sender',
                      hint: 'Nama instansi pengirim',
                      icon: Icons.apartment_rounded,
                    ),
                    _textField(
                      controller: _subjectController,
                      label: 'Perihal',
                      field: 'subject',
                      hint: 'Ringkasan isi surat',
                      icon: Icons.subject_rounded,
                      maxLines: 2,
                    ),
                    _sifatField(theme),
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
              : const Icon(Icons.save_rounded, size: 20),
          label: Text(_saving ? 'Menyimpan…' : 'Simpan surat'),
        ),
      ),
    );
  }

  Widget _textField({
    required TextEditingController controller,
    required String label,
    required String field,
    String? hint,
    IconData? icon,
    TextInputType? keyboardType,
    int maxLines = 1,
    List<TextInputFormatter>? inputFormatters,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        keyboardType: keyboardType,
        maxLines: maxLines,
        inputFormatters: inputFormatters,
        textCapitalization: TextCapitalization.sentences,
        decoration: InputDecoration(
          labelText: label,
          hintText: hint,
          prefixIcon: icon == null ? null : Icon(icon, size: 19),
          errorText: _firstError(field),
        ),
        validator: (value) {
          if (value == null || value.trim().isEmpty) {
            return '$label wajib diisi.';
          }
          return null;
        },
      ),
    );
  }

  Widget _dateField({
    required String label,
    required String field,
    required DateTime date,
    required VoidCallback onTap,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(14),
        child: InputDecorator(
          decoration: InputDecoration(
            labelText: label,
            prefixIcon: const Icon(Icons.event_rounded, size: 19),
            errorText: _firstError(field),
            suffixIcon: const Icon(Icons.expand_more_rounded, size: 20),
          ),
          child: Text(
            formatTanggal(date),
            style: Theme.of(context).textTheme.bodyLarge,
          ),
        ),
      ),
    );
  }

  Widget _sifatField(ThemeData theme) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Text('Sifat surat', style: theme.textTheme.titleSmall),
        ),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: _meta.sifat.map((option) {
            return FilterChip(
              label: Text(option.label),
              selected: _sifat.contains(option.value),
              onSelected: (selected) {
                setState(() {
                  if (selected) {
                    _sifat.add(option.value);
                  } else {
                    _sifat.remove(option.value);
                  }
                });
              },
            );
          }).toList(),
        ),
      ],
    );
  }
}
