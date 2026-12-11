import 'package:flutter/material.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/widgets/app_card.dart';
import '../../models/user_account.dart';

/// Formulir penambahan / perubahan akun pengguna.
class PenggunaFormScreen extends StatefulWidget {
  const PenggunaFormScreen({super.key, this.user});

  final UserAccount? user;

  @override
  State<PenggunaFormScreen> createState() => _PenggunaFormScreenState();
}

class _PenggunaFormScreenState extends State<PenggunaFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _nameController;
  late final TextEditingController _aliasController;
  late final TextEditingController _kodeBidangController;
  late final TextEditingController _emailController;
  late final TextEditingController _phoneController;
  late final TextEditingController _passwordController;
  late final TextEditingController _confirmController;

  late bool _isAdmin;
  bool _saving = false;
  bool _obscure = true;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  bool get _isEditing => widget.user != null;

  @override
  void initState() {
    super.initState();

    final user = widget.user;
    _nameController = TextEditingController(text: user?.name ?? '');
    _aliasController = TextEditingController(text: user?.alias ?? '');
    _kodeBidangController =
        TextEditingController(text: user?.kodeBidang ?? '');
    _emailController = TextEditingController(text: user?.email ?? '');
    _phoneController = TextEditingController(text: user?.phone ?? '');
    _passwordController = TextEditingController();
    _confirmController = TextEditingController();
    _isAdmin = user?.isAdmin ?? false;
  }

  @override
  void dispose() {
    _nameController.dispose();
    _aliasController.dispose();
    _kodeBidangController.dispose();
    _emailController.dispose();
    _phoneController.dispose();
    _passwordController.dispose();
    _confirmController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    if (_passwordController.text != _confirmController.text) {
      setState(() {
        _errors = <String, List<String>>{
          'password_confirmation': <String>['Konfirmasi password tidak cocok.'],
        };
      });
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final repository = AppScope.of(context).users;

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    final payload = <String, dynamic>{
      'name': _nameController.text.trim(),
      'alias': _aliasController.text.trim(),
      'kode_bidang': _kodeBidangController.text.trim(),
      'email': _emailController.text.trim(),
      'phone': _phoneController.text.trim(),
      'is_admin': _isAdmin ? 1 : 0,
    };

    if (_passwordController.text.isNotEmpty || !_isEditing) {
      payload['password'] = _passwordController.text;
      payload['password_confirmation'] = _confirmController.text;
    }

    try {
      final user = _isEditing
          ? await repository.update(widget.user!.id, payload)
          : await repository.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            'Pengguna ${user.name} berhasil '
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
        title: Text(_isEditing ? 'Ubah Pengguna' : 'Tambah Pengguna'),
      ),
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
                    _textField(
                      controller: _nameController,
                      label: 'Nama bidang',
                      field: 'name',
                      icon: Icons.business_rounded,
                      required: true,
                    ),
                    _textField(
                      controller: _aliasController,
                      label: 'Alias',
                      field: 'alias',
                      hint: 'Nama singkat bidang',
                      icon: Icons.short_text_rounded,
                    ),
                    _textField(
                      controller: _kodeBidangController,
                      label: 'Kode bidang',
                      field: 'kode_bidang',
                      hint: 'Contoh: 408.37.06',
                      icon: Icons.pin_outlined,
                    ),
                    _textField(
                      controller: _emailController,
                      label: 'Email',
                      field: 'email',
                      icon: Icons.mail_outline_rounded,
                      keyboardType: TextInputType.emailAddress,
                      required: true,
                    ),
                    _textField(
                      controller: _phoneController,
                      label: 'Nomor WhatsApp',
                      field: 'phone',
                      hint: '081234567890',
                      icon: Icons.phone_iphone_rounded,
                      keyboardType: TextInputType.phone,
                    ),
                    _textField(
                      controller: _passwordController,
                      label: _isEditing ? 'Password baru (opsional)' : 'Password',
                      field: 'password',
                      icon: Icons.lock_outline_rounded,
                      obscure: _obscure,
                      onToggleObscure: () =>
                          setState(() => _obscure = !_obscure),
                      required: !_isEditing,
                    ),
                    _textField(
                      controller: _confirmController,
                      label: 'Konfirmasi password',
                      field: 'password_confirmation',
                      icon: Icons.lock_reset_rounded,
                      obscure: _obscure,
                      required: !_isEditing,
                    ),
                    SwitchListTile(
                      contentPadding: EdgeInsets.zero,
                      value: _isAdmin,
                      title: const Text('Administrator'),
                      subtitle: const Text(
                        'Administrator dapat mengelola pengguna, pegawai, dan '
                        'profil instansi.',
                      ),
                      onChanged: (value) => setState(() => _isAdmin = value),
                    ),
                    if (_firstError('is_admin') != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 4),
                        child: Text(
                          _firstError('is_admin')!,
                          style: TextStyle(
                            color: theme.colorScheme.error,
                            fontSize: 12,
                          ),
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
              : const Icon(Icons.save_rounded, size: 20),
          label: Text(_saving ? 'Menyimpan…' : 'Simpan pengguna'),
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
    IconData? icon,
    TextInputType? keyboardType,
    bool obscure = false,
    VoidCallback? onToggleObscure,
    bool required = false,
  }) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: TextFormField(
        controller: controller,
        keyboardType: keyboardType,
        obscureText: obscure,
        textCapitalization: field == 'email'
            ? TextCapitalization.none
            : TextCapitalization.words,
        decoration: InputDecoration(
          labelText: label,
          hintText: hint,
          prefixIcon: icon == null ? null : Icon(icon, size: 19),
          suffixIcon: onToggleObscure == null
              ? null
              : IconButton(
                  onPressed: onToggleObscure,
                  icon: Icon(
                    obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined,
                    size: 19,
                  ),
                ),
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
