import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/widgets/app_card.dart';
import '../../models/pegawai.dart';

/// Formulir penambahan / perubahan data pegawai.
class PegawaiFormScreen extends StatefulWidget {
  const PegawaiFormScreen({super.key, this.pegawai});

  final Pegawai? pegawai;

  @override
  State<PegawaiFormScreen> createState() => _PegawaiFormScreenState();
}

class _PegawaiFormScreenState extends State<PegawaiFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _namaController;
  late final TextEditingController _nipController;
  late final TextEditingController _jabatanController;
  late final TextEditingController _phoneController;

  PegawaiMeta _meta = PegawaiMeta.empty;
  int? _bidangId;

  bool _loadingMeta = false;
  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  bool get _isEditing => widget.pegawai != null;

  @override
  void initState() {
    super.initState();

    final pegawai = widget.pegawai;
    _namaController = TextEditingController(text: pegawai?.nama ?? '');
    _nipController = TextEditingController(text: pegawai?.nip ?? '');
    _jabatanController = TextEditingController(text: pegawai?.jabatan ?? '');
    _phoneController = TextEditingController(text: pegawai?.nomorHp ?? '');
    _bidangId = pegawai?.userId;

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _loadMeta();
      }
    });
  }

  @override
  void dispose() {
    _namaController.dispose();
    _nipController.dispose();
    _jabatanController.dispose();
    _phoneController.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    setState(() => _loadingMeta = true);

    try {
      final meta = await AppScope.of(context).pegawai.meta();
      if (!mounted) {
        return;
      }
      setState(() {
        _meta = meta;
        _loadingMeta = false;
        if (_bidangId == null && meta.bidangOptions.isNotEmpty) {
          _bidangId = meta.bidangOptions.first.id;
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

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    if (_bidangId == null) {
      setState(() {
        _errors = <String, List<String>>{
          'user_id': <String>['Bidang wajib dipilih.'],
        };
      });
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final repository = AppScope.of(context).pegawai;

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    final payload = <String, dynamic>{
      'nama': _namaController.text.trim(),
      'nip': _nipController.text.trim(),
      'jabatan': _jabatanController.text.trim(),
      'nomor_hp': _phoneController.text.trim(),
      'user_id': _bidangId,
    };

    try {
      final pegawai = _isEditing
          ? await repository.update(widget.pegawai!.id, payload)
          : await repository.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            'Pegawai ${pegawai.nama} berhasil '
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
        title: Text(_isEditing ? 'Ubah Pegawai' : 'Tambah Pegawai'),
      ),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
            children: <Widget>[
              if (_error != null) _errorBanner(theme),
              if (_loadingMeta)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 8),
                  child: LinearProgressIndicator(),
                ),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    _textField(
                      controller: _namaController,
                      label: 'Nama pegawai',
                      field: 'nama',
                      icon: Icons.person_outline_rounded,
                      required: true,
                    ),
                    _textField(
                      controller: _nipController,
                      label: 'NIP',
                      field: 'nip',
                      hint: 'Hanya angka',
                      icon: Icons.badge_outlined,
                      keyboardType: TextInputType.number,
                      inputFormatters: <TextInputFormatter>[
                        FilteringTextInputFormatter.digitsOnly,
                      ],
                      required: true,
                    ),
                    _textField(
                      controller: _jabatanController,
                      label: 'Jabatan',
                      field: 'jabatan',
                      icon: Icons.work_outline_rounded,
                    ),
                    _textField(
                      controller: _phoneController,
                      label: 'Nomor WhatsApp',
                      field: 'nomor_hp',
                      hint: '081234567890',
                      icon: Icons.phone_iphone_rounded,
                      keyboardType: TextInputType.phone,
                    ),
                    _bidangField(theme),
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
          label: Text(_saving ? 'Menyimpan…' : 'Simpan pegawai'),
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

  Widget _bidangField(ThemeData theme) {
    final options = _meta.bidangOptions;

    if (!_loadingMeta && options.isEmpty) {
      return Text(
        'Belum ada akun pengguna. Tambahkan pengguna terlebih dahulu.',
        style: theme.textTheme.bodySmall,
      );
    }

    return DropdownButtonFormField<int>(
      value: options.any((option) => option.id == _bidangId)
          ? _bidangId
          : null,
      isExpanded: true,
      decoration: InputDecoration(
        labelText: 'Bidang',
        prefixIcon: const Icon(Icons.apartment_rounded, size: 19),
        errorText: _firstError('user_id'),
      ),
      items: options
          .map(
            (option) => DropdownMenuItem<int>(
              value: option.id,
              child: Text(option.label, overflow: TextOverflow.ellipsis),
            ),
          )
          .toList(),
      onChanged: (value) => setState(() => _bidangId = value),
    );
  }

  Widget _textField({
    required TextEditingController controller,
    required String label,
    required String field,
    String? hint,
    IconData? icon,
    TextInputType? keyboardType,
    List<TextInputFormatter>? inputFormatters,
    bool required = false,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        keyboardType: keyboardType,
        inputFormatters: inputFormatters,
        textCapitalization: TextCapitalization.words,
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
}
