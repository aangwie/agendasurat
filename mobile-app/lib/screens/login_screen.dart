import 'package:flutter/material.dart';

import '../core/api/api_exception.dart';
import '../core/config/app_config.dart';
import '../core/state/app_scope.dart';
import '../core/theme/app_colors.dart';
import '../core/widgets/app_card.dart';
import '../core/widgets/app_logo.dart';

/// Halaman masuk aplikasi (email + kata sandi + alamat server).
class LoginScreen extends StatefulWidget {
  const LoginScreen({super.key});

  @override
  State<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends State<LoginScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();
  final TextEditingController _emailController = TextEditingController();
  final TextEditingController _passwordController = TextEditingController();
  final TextEditingController _serverController =
      TextEditingController(text: AppConfig.defaultBaseUrl);

  bool _obscurePassword = true;
  bool _submitting = false;
  bool _serverInitialized = false;
  String? _error;

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();

    if (!_serverInitialized) {
      _serverInitialized = true;
      final baseUrl = AppScope.of(context).session.baseUrl;
      if (baseUrl.isNotEmpty) {
        _serverController.text = baseUrl;
      }
    }
  }

  @override
  void dispose() {
    _emailController.dispose();
    _passwordController.dispose();
    _serverController.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    FocusScope.of(context).unfocus();

    setState(() {
      _submitting = true;
      _error = null;
    });

    try {
      await AppScope.of(context).session.login(
            email: _emailController.text.trim(),
            password: _passwordController.text,
            serverUrl: _serverController.text.trim(),
          );
      // Root widget otomatis menampilkan HomeShell setelah status berubah.
    } on ApiException catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _submitting = false;
        _error = error.message;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _submitting = false;
        _error = 'Tidak dapat masuk: $error';
      });
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final institution = AppScope.of(context).session.institution;

    return Scaffold(
      body: ListView(
        padding: EdgeInsets.zero,
        children: <Widget>[
          Container(
            width: double.infinity,
            padding: EdgeInsets.fromLTRB(
              22,
              MediaQuery.of(context).padding.top + 30,
              22,
              30,
            ),
            decoration: const BoxDecoration(
              gradient: AppColors.brandGradient,
              borderRadius: BorderRadius.vertical(
                bottom: Radius.circular(28),
              ),
            ),
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: <Widget>[
                AppLogo(
                  onDark: true,
                  size: 50,
                  title: institution?.name ?? AppConfig.appName,
                  subtitle: institution?.government ?? 'Tata Usaha Digital',
                ),
                const SizedBox(height: 24),
                Text(
                  'Kelola surat & agenda kantor tanpa tumpukan kertas.',
                  style: theme.textTheme.headlineSmall?.copyWith(
                    color: Colors.white,
                    height: 1.25,
                  ),
                ),
                const SizedBox(height: 8),
                Text(
                  'Masuk untuk melihat surat masuk, arsip surat, agenda, dan '
                  'jadwal kegiatan yang tersimpan di server.',
                  style: theme.textTheme.bodySmall?.copyWith(
                    color: Colors.white.withOpacity(0.7),
                  ),
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(20, 22, 20, 30),
            child: AppCard(
              padding: const EdgeInsets.all(18),
              child: Form(
                key: _formKey,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: _formFields(theme),
                ),
              ),
            ),
          ),
        ],
      ),
    );
  }

  List<Widget> _formFields(ThemeData theme) {
    return <Widget>[
      Text('Masuk ke akun Anda', style: theme.textTheme.titleMedium),
      const SizedBox(height: 4),
      Text(
        'Gunakan email dan kata sandi akun Agenda Surat.',
        style: theme.textTheme.bodySmall,
      ),
      const SizedBox(height: 18),
      if (_error != null) ...<Widget>[
        _errorBanner(theme),
        const SizedBox(height: 14),
      ],
      _emailField(),
      const SizedBox(height: 12),
      _passwordField(),
      const SizedBox(height: 12),
      _serverField(),
      const SizedBox(height: 20),
      _submitButton(),
      const SizedBox(height: 12),
      Text(
        'Aplikasi ini membaca data langsung dari server Laravel Agenda '
        'Surat, sehingga tidak perlu sinkronisasi manual.',
        textAlign: TextAlign.center,
        style: theme.textTheme.bodySmall,
      ),
    ];
  }

  Widget _errorBanner(ThemeData theme) {
    return Container(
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
    );
  }

  Widget _emailField() {
    return TextFormField(
      controller: _emailController,
      keyboardType: TextInputType.emailAddress,
      autofillHints: const <String>[AutofillHints.email],
      decoration: const InputDecoration(
        labelText: 'Email',
        hintText: 'nama@instansi.go.id',
        prefixIcon: Icon(Icons.alternate_email_rounded, size: 19),
      ),
      validator: (value) {
        final text = value?.trim() ?? '';
        if (text.isEmpty) {
          return 'Email wajib diisi.';
        }
        if (!text.contains('@')) {
          return 'Format email tidak valid.';
        }
        return null;
      },
    );
  }

  Widget _passwordField() {
    return TextFormField(
      controller: _passwordController,
      obscureText: _obscurePassword,
      autofillHints: const <String>[AutofillHints.password],
      decoration: InputDecoration(
        labelText: 'Kata sandi',
        prefixIcon: const Icon(Icons.lock_outline_rounded, size: 19),
        suffixIcon: IconButton(
          tooltip: _obscurePassword
              ? 'Tampilkan kata sandi'
              : 'Sembunyikan kata sandi',
          icon: Icon(
            _obscurePassword
                ? Icons.visibility_outlined
                : Icons.visibility_off_outlined,
            size: 19,
          ),
          onPressed: () => setState(
            () => _obscurePassword = !_obscurePassword,
          ),
        ),
      ),
      validator: (value) {
        if (value == null || value.isEmpty) {
          return 'Kata sandi wajib diisi.';
        }
        return null;
      },
      onFieldSubmitted: (_) => _submit(),
    );
  }

  Widget _serverField() {
    return TextFormField(
      controller: _serverController,
      keyboardType: TextInputType.url,
      autocorrect: false,
      decoration: const InputDecoration(
        labelText: 'Alamat server',
        hintText: 'https://agendasurat.mufind.net',
        prefixIcon: Icon(Icons.dns_outlined, size: 19),
        helperText: 'Produksi: agendasurat.mufind.net • Lokal: 10.0.2.2:8000',
        helperMaxLines: 2,
      ),
      validator: (value) {
        if (value == null || value.trim().isEmpty) {
          return 'Alamat server wajib diisi.';
        }
        return null;
      },
    );
  }

  Widget _submitButton() {
    return FilledButton.icon(
      onPressed: _submitting ? null : _submit,
      icon: _submitting
          ? const SizedBox(
              width: 18,
              height: 18,
              child: CircularProgressIndicator(
                strokeWidth: 2,
                color: Colors.white,
              ),
            )
          : const Icon(Icons.login_rounded, size: 20),
      label: Text(_submitting ? 'Memeriksa…' : 'Masuk'),
    );
  }
}
