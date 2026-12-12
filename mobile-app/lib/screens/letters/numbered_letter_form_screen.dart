import 'package:flutter/material.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../models/letter_number_request.dart';
import '../../models/numbered_letter.dart';

/// Formulir penambahan / perubahan arsip surat bernomor.
class NumberedLetterFormScreen extends StatefulWidget {
  const NumberedLetterFormScreen({
    super.key,
    required this.module,
    this.letter,
    this.responseRequest,
  });

  final LetterModule module;
  final NumberedLetter? letter;

  /// Permintaan nomor yang sedang ditanggapi administrator.
  final LetterNumberRequest? responseRequest;

  @override
  State<NumberedLetterFormScreen> createState() =>
      _NumberedLetterFormScreenState();
}

class _NumberedLetterFormScreenState extends State<NumberedLetterFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _prefixController;
  late final TextEditingController _subjectController;

  NumberedLetterMeta _meta = NumberedLetterMeta.empty();
  late DateTime _letterDate;

  late int _year;
  late int _month;
  late String _code;
  late String _subCode;
  int? _bidangUserId;

  bool _loadingMeta = false;
  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  bool get _isEditing => widget.letter != null;

  @override
  void initState() {
    super.initState();

    final letter = widget.letter;
    final response = widget.responseRequest;
    final now = DateTime.now();
    final initialDate = response?.letterDate ?? letter?.letterDate ?? now;

    _prefixController = TextEditingController(
      text: response?.letterPrefix ?? letter?.letterPrefix ?? '',
    );
    _subjectController = TextEditingController(
      text: response?.subject ?? letter?.subject ?? '',
    );

    _letterDate = initialDate;
    _year = response != null
        ? initialDate.year
        : (letter?.year ?? now.year);
    _month = response != null
        ? initialDate.month
        : (letter?.month ?? now.month);
    _code = letter?.code ?? '00';
    _subCode = letter?.subCode ?? '01';

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _loadMeta();
      }
    });
  }

  @override
  void dispose() {
    _prefixController.dispose();
    _subjectController.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    setState(() => _loadingMeta = true);

    try {
      final meta = await AppScope.of(context).numbered(widget.module).meta();
      if (!mounted) {
        return;
      }

      setState(() {
        _meta = meta;
        _loadingMeta = false;

        if (!_isEditing) {
          final response = widget.responseRequest;

          if (response != null) {
            // Tanggapi permintaan: tanggal surat permintaan menentukan tahun
            // dan bulan nomor urut, sedangkan bidang mengikuti pemohon.
            _year = response.letterDate?.year ?? meta.defaults.year;
            _month = response.letterDate?.month ?? meta.defaults.month;
            _bidangUserId = response.userId;
            _subCode = meta.defaults.subCode;
          } else {
            _year = meta.defaults.year;
            _month = meta.defaults.month;
            _code = meta.defaults.code;
            _subCode = meta.defaults.subCode;
            _bidangUserId = meta.defaults.bidangUserId;
          }

          if (!meta.codesForMonth(_month).contains(_code)) {
            final codes = meta.codesForMonth(_month);
            _code = codes.isEmpty ? '00' : codes.first;
          }
        }
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _loadingMeta = false;
        _error = error.toString();
      });
    }
  }

  List<String> get _monthCodes => _meta.codesForMonth(_month);

  String get _kodeBidang {
    final letter = widget.letter;
    if (letter != null) {
      return letter.kodeBidang ?? _meta.currentUserKodeBidang ?? '—';
    }

    if (_meta.canSelectBidang) {
      BidangUserOption? selected;
      for (final option in _meta.bidangUsers) {
        if (option.id == _bidangUserId) {
          selected = option;
          break;
        }
      }
      return selected?.kodeBidang ?? '—';
    }

    return _meta.currentUserKodeBidang ?? '—';
  }

  String get _previewNumber {
    final prefix = _prefixController.text.trim();
    return '$prefix/$_code$_subCode/$_kodeBidang/$_year';
  }

  void _onMonthChanged(int? month) {
    if (month == null) {
      return;
    }
    setState(() {
      _month = month;
      final codes = _meta.codesForMonth(month);
      if (!codes.contains(_code) && codes.isNotEmpty) {
        _code = codes.first;
      }
    });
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

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    if (!_isEditing && _meta.canSelectBidang && _bidangUserId == null) {
      setState(() {
        _errors = <String, List<String>>{
          'bidang_user_id': <String>['Bidang pemilik surat wajib dipilih.'],
        };
      });
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final repository = AppScope.of(context).numbered(widget.module);

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    final payload = <String, dynamic>{
      'letter_prefix': _prefixController.text.trim(),
      'subject': _subjectController.text.trim(),
      'letter_date': toApiDate(_letterDate),
    };

    if (!_isEditing) {
      payload.addAll(<String, dynamic>{
        'year': _year,
        'month': _month,
        'code': _code,
        'sub_code': _subCode,
        'bidang_user_id': _bidangUserId,
      });

      if (widget.responseRequest != null) {
        payload['request_id'] = widget.responseRequest!.id;
      }
    }

    try {
      final letter = _isEditing
          ? await repository.update(widget.letter!.id, payload)
          : await repository.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            '${widget.module.title} ${letter.letterNumber} berhasil '
            '${_isEditing ? 'diperbarui' : 'ditambahkan'}.',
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
          _isEditing
              ? 'Ubah ${widget.module.title}'
              : widget.responseRequest != null
                  ? 'Tanggapi Permintaan'
                  : 'Tambah ${widget.module.title}',
        ),
      ),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
            children: <Widget>[
              if (_error != null) _errorBanner(theme),
              if (widget.responseRequest != null && !_isEditing)
                _responseBanner(theme),
              if (_loadingMeta)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 8),
                  child: LinearProgressIndicator(),
                ),
              if (!_isEditing) _numberingCard(theme),
              if (!_isEditing) const SizedBox(height: 12),
              _contentCard(theme),
              if (!_isEditing) ...<Widget>[
                const SizedBox(height: 12),
                _previewCard(theme),
              ],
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

  Widget _responseBanner(ThemeData theme) {
    final request = widget.responseRequest!;

    return Container(
      margin: const EdgeInsets.only(bottom: 12),
      padding: const EdgeInsets.all(12),
      decoration: BoxDecoration(
        color: theme.colorScheme.primary.withOpacity(0.06),
        borderRadius: BorderRadius.circular(12),
        border: Border.all(color: theme.colorScheme.primary.withOpacity(0.25)),
      ),
      child: Row(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Icon(
            Icons.mark_email_read_outlined,
            size: 18,
            color: theme.colorScheme.primary,
          ),
          const SizedBox(width: 8),
          Expanded(
            child: Text(
              'Menanggapi permintaan nomor dari ${request.bidangName}. '
              'Nomor kode, perihal, dan tanggal sudah diisi otomatis. '
              'Pilih kode dan subkode arsip yang belum terpakai.',
              style: theme.textTheme.bodySmall,
            ),
          ),
        ],
      ),
    );
  }

  Widget _numberingCard(ThemeData theme) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text('Penomoran surat', style: theme.textTheme.titleSmall),
          const SizedBox(height: 12),
          Row(
            children: <Widget>[
              Expanded(child: _yearField()),
              const SizedBox(width: 10),
              Expanded(child: _monthField()),
            ],
          ),
          const SizedBox(height: 12),
          Row(
            children: <Widget>[
              Expanded(child: _codeField()),
              const SizedBox(width: 10),
              Expanded(child: _subCodeField()),
            ],
          ),
          if (_meta.canSelectBidang) ...<Widget>[
            const SizedBox(height: 12),
            _bidangField(),
          ],
        ],
      ),
    );
  }

  Widget _yearField() {
    final years = _meta.years.isEmpty
        ? <int>[DateTime.now().year]
        : _meta.years;

    return DropdownButtonFormField<int>(
      value: years.contains(_year) ? _year : years.first,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Tahun',
        prefixIcon: const Icon(Icons.calendar_today_outlined, size: 19),
        errorText: _firstError('year'),
      ),
      items: years
          .map(
            (year) => DropdownMenuItem<int>(
              value: year,
              child: Text(year.toString()),
            ),
          )
          .toList(),
      onChanged: (value) => setState(() => _year = value ?? _year),
    );
  }

  Widget _monthField() {
    final months = _meta.months.isEmpty
        ? <NumberedMonthOption>[
            for (var index = 1; index <= 12; index++)
              NumberedMonthOption(
                value: index,
                label: formatBulanPanjang(index),
              ),
          ]
        : _meta.months;

    return DropdownButtonFormField<int>(
      value: months.any((option) => option.value == _month)
          ? _month
          : months.first.value,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Bulan',
        prefixIcon: const Icon(Icons.calendar_view_month_rounded, size: 19),
        errorText: _firstError('month'),
      ),
      items: months
          .map(
            (option) => DropdownMenuItem<int>(
              value: option.value,
              child: Text(option.label),
            ),
          )
          .toList(),
      onChanged: _onMonthChanged,
    );
  }

  Widget _codeField() {
    final codes = _monthCodes;

    return DropdownButtonFormField<String>(
      value: codes.contains(_code) ? _code : (codes.isEmpty ? null : codes.first),
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Kode',
        prefixIcon: const Icon(Icons.tag_rounded, size: 19),
        errorText: _firstError('code'),
      ),
      items: codes
          .map(
            (code) => DropdownMenuItem<String>(
              value: code,
              child: Text(code),
            ),
          )
          .toList(),
      onChanged: (value) => setState(() => _code = value ?? _code),
    );
  }

  Widget _subCodeField() {
    final subCodes =
        _meta.subCodes.isEmpty ? <String>['01'] : _meta.subCodes;

    return DropdownButtonFormField<String>(
      value: subCodes.contains(_subCode) ? _subCode : subCodes.first,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Subkode',
        prefixIcon: const Icon(Icons.numbers_rounded, size: 19),
        errorText: _firstError('sub_code'),
      ),
      items: subCodes
          .map(
            (subCode) => DropdownMenuItem<String>(
              value: subCode,
              child: Text(subCode),
            ),
          )
          .toList(),
      onChanged: (value) => setState(() => _subCode = value ?? _subCode),
    );
  }

  Widget _bidangField() {
    final options = _meta.bidangUsers;

    if (options.isEmpty) {
      return Text(
        'Belum ada akun bidang berkode. Lengkapi kode bidang pengguna '
        'terlebih dahulu melalui menu Pengguna.',
        style: Theme.of(context).textTheme.bodySmall,
      );
    }

    return DropdownButtonFormField<int>(
      value: options.any((option) => option.id == _bidangUserId)
          ? _bidangUserId
          : null,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Bidang pemilik surat',
        prefixIcon: const Icon(Icons.apartment_rounded, size: 19),
        errorText: _firstError('bidang_user_id'),
      ),
      items: options
          .map(
            (option) => DropdownMenuItem<int>(
              value: option.id,
              child: Text(option.label, overflow: TextOverflow.ellipsis),
            ),
          )
          .toList(),
      onChanged: (value) => setState(() => _bidangUserId = value),
    );
  }

  Widget _contentCard(ThemeData theme) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          _textField(
            controller: _prefixController,
            label: 'Kode depan nomor surat',
            field: 'letter_prefix',
            hint: 'Contoh: 400.3.5',
            icon: Icons.folder_outlined,
            required: true,
          ),
          _dateField(theme),
          _textField(
            controller: _subjectController,
            label: 'Perihal',
            field: 'subject',
            hint: 'Ringkasan isi surat',
            icon: Icons.subject_rounded,
            maxLines: 2,
          ),
          if (_isEditing) ...<Widget>[
            const SizedBox(height: 4),
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                Icon(
                  Icons.info_outline_rounded,
                  size: 16,
                  color: theme.colorScheme.onSurfaceVariant,
                ),
                const SizedBox(width: 6),
                Expanded(
                  child: Text(
                    'Tahun, bulan, kode, dan bidang tidak dapat diubah. '
                    'Nomor surat: ${widget.letter!.letterNumber}.',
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

  Widget _previewCard(ThemeData theme) {
    return AppCard(
      color: theme.colorScheme.primary.withOpacity(0.04),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Text('Pratinjau nomor surat', style: theme.textTheme.labelMedium),
          const SizedBox(height: 6),
          SelectableText(
            _previewNumber,
            style: theme.textTheme.titleMedium?.copyWith(
              fontWeight: FontWeight.w800,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            'Nomor akhir disusun ulang oleh server saat disimpan.',
            style: theme.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }

  Widget _textField({
    required TextEditingController controller,
    required String label,
    required String field,
    String? hint,
    IconData? icon,
    int maxLines = 1,
    bool required = false,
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
        validator: (value) {
          if (required && (value == null || value.trim().isEmpty)) {
            return '$label wajib diisi.';
          }
          return null;
        },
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
            labelText: 'Tanggal surat',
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
}
