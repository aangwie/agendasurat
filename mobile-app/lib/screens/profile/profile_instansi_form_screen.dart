import 'package:flutter/material.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/pickers.dart';
import '../../core/widgets/app_card.dart';
import '../../models/institution.dart';

/// Formulir perubahan profil instansi (khusus administrator).
class ProfileInstansiFormScreen extends StatefulWidget {
  const ProfileInstansiFormScreen({super.key});

  @override
  State<ProfileInstansiFormScreen> createState() =>
      _ProfileInstansiFormScreenState();
}

class _ProfileInstansiFormScreenState
    extends State<ProfileInstansiFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _governmentController;
  late final TextEditingController _institutionController;
  late final TextEditingController _addressController;
  late final TextEditingController _websiteController;
  late final TextEditingController _emailController;

  Institution? _institution;
  String? _logoPath;
  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  @override
  void initState() {
    super.initState();

    final institution = AppScope.of(context).session.institution;
    _institution = institution;
    _governmentController = TextEditingController(
      text: institution?.governmentName ?? institution?.government ?? '',
    );
    _institutionController = TextEditingController(
      text: institution?.institutionName ?? institution?.name ?? '',
    );
    _addressController = TextEditingController(text: institution?.address ?? '');
    _websiteController = TextEditingController(text: institution?.website ?? '');
    _emailController = TextEditingController(text: institution?.email ?? '');

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _loadInstitution();
      }
    });
  }

  @override
  void dispose() {
    _governmentController.dispose();
    _institutionController.dispose();
    _addressController.dispose();
    _websiteController.dispose();
    _emailController.dispose();
    super.dispose();
  }

  Future<void> _loadInstitution() async {
    try {
      final institution = await AppScope.of(context).profile.institution();
      if (!mounted) {
        return;
      }
      setState(() {
        _institution = institution;
        _governmentController.text =
            institution.governmentName ?? institution.government;
        _institutionController.text =
            institution.institutionName ?? institution.name;
        _addressController.text = institution.address ?? '';
        _websiteController.text = institution.website ?? '';
        _emailController.text = institution.email ?? '';
      });
    } catch (_) {
      // Data dari sesi tetap dipakai bila server tidak dapat dihubungi.
    }
  }

  Future<void> _pickLogo() async {
    final path = await pickFilePath(
      extensions: <String>['jpg', 'jpeg', 'png', 'webp'],
      dialogTitle: 'Pilih logo instansi',
    );

    if (path != null) {
      setState(() => _logoPath = path);
    }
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

    try {
      await services.profile.updateInstitution(
        governmentName: _governmentController.text.trim(),
        institutionName: _institutionController.text.trim(),
        address: _addressController.text.trim(),
        website: _websiteController.text.trim(),
        email: _emailController.text.trim(),
        logoPath: _logoPath,
      );

      await services.session.refreshProfile();

      messenger.showSnackBar(
        const SnackBar(content: Text('Profil instansi berhasil diperbarui.')),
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
    final apiClient = AppScope.of(context).apiClient;

    final logoUrl = _institution?.logoUrl;

    return Scaffold(
      appBar: AppBar(title: const Text('Profil Instansi')),
      body: SafeArea(
        child: Form(
          key: _formKey,
          child: ListView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 120),
            children: <Widget>[
              if (_error != null) _errorBanner(theme),
              AppCard(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Text('Logo instansi', style: theme.textTheme.titleSmall),
                    const SizedBox(height: 10),
                    Row(
                      children: <Widget>[
                        Container(
                          width: 64,
                          height: 64,
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(12),
                            border: Border.all(
                              color: theme.colorScheme.outlineVariant,
                            ),
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: logoUrl == null
                              ? Icon(
                                  Icons.image_outlined,
                                  color: theme.colorScheme.onSurfaceVariant,
                                )
                              : Image.network(
                                  apiClient.absoluteUrl(logoUrl),
                                  fit: BoxFit.contain,
                                  errorBuilder: (_, __, ___) => Icon(
                                    Icons.broken_image_outlined,
                                    color: theme.colorScheme.onSurfaceVariant,
                                  ),
                                ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Column(
                            crossAxisAlignment: CrossAxisAlignment.start,
                            children: <Widget>[
                              OutlinedButton.icon(
                                onPressed: _pickLogo,
                                icon: const Icon(Icons.upload_rounded, size: 18),
                                label: const Text('Pilih logo'),
                              ),
                              const SizedBox(height: 4),
                              Text(
                                _logoPath == null
                                    ? 'JPG, PNG, atau WEBP. Maks. 10 MB.'
                                    : _logoPath!.split(RegExp(r'[\\/]')).last,
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                                style: theme.textTheme.bodySmall,
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                    if (_firstError('logo') != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 6),
                        child: Text(
                          _firstError('logo')!,
                          style: TextStyle(
                            color: theme.colorScheme.error,
                            fontSize: 12,
                          ),
                        ),
                      ),
                    const SizedBox(height: 16),
                    _textField(
                      controller: _governmentController,
                      label: 'Nama pemerintah',
                      field: 'government_name',
                      hint: 'Pemerintah Kabupaten …',
                      required: true,
                    ),
                    _textField(
                      controller: _institutionController,
                      label: 'Nama instansi',
                      field: 'institution_name',
                      hint: 'Dinas Komunikasi dan Informatika',
                      required: true,
                    ),
                    _textField(
                      controller: _addressController,
                      label: 'Alamat',
                      field: 'address',
                      maxLines: 2,
                    ),
                    _textField(
                      controller: _websiteController,
                      label: 'Website',
                      field: 'website',
                      hint: 'https://contoh.go.id',
                    ),
                    _textField(
                      controller: _emailController,
                      label: 'Email',
                      field: 'email',
                      keyboardType: TextInputType.emailAddress,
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
              : const Icon(Icons.save_rounded, size: 20),
          label: Text(_saving ? 'Menyimpan…' : 'Simpan profil'),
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
    String? hint,
    TextInputType? keyboardType,
    int maxLines = 1,
    bool required = false,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        keyboardType: keyboardType,
        maxLines: maxLines,
        textCapitalization: TextCapitalization.sentences,
        decoration: InputDecoration(
          labelText: label,
          hintText: hint,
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
