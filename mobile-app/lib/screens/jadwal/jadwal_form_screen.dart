import 'package:flutter/material.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../models/jadwal.dart';

/// Formulir penambahan / perubahan jadwal kegiatan.
class JadwalFormScreen extends StatefulWidget {
  const JadwalFormScreen({super.key, this.jadwal});

  final JadwalKegiatan? jadwal;

  @override
  State<JadwalFormScreen> createState() => _JadwalFormScreenState();
}

class _JadwalFormScreenState extends State<JadwalFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _acaraController;
  late final TextEditingController _tempatController;

  late DateTime _tanggal;
  TimeOfDay? _jam;
  final Set<int> _pegawaiIds = <int>{};

  JadwalMeta _meta = JadwalMeta.empty;
  bool _loadingMeta = false;
  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  bool get _isEditing => widget.jadwal != null;

  @override
  void initState() {
    super.initState();

    final jadwal = widget.jadwal;
    _acaraController = TextEditingController(text: jadwal?.acara ?? '');
    _tempatController = TextEditingController(text: jadwal?.tempat ?? '');
    _tanggal = jadwal?.tanggal ?? DateTime.now();
    _jam = parseJam(jadwal?.jam);

    if (jadwal != null) {
      _pegawaiIds.addAll(jadwal.pegawaiIds);
    }

    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _loadMeta();
      }
    });
  }

  @override
  void dispose() {
    _acaraController.dispose();
    _tempatController.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    setState(() => _loadingMeta = true);

    try {
      final meta = await AppScope.of(context).jadwal.meta();
      if (!mounted) {
        return;
      }

      setState(() {
        _meta = meta;
        _loadingMeta = false;

        // Pilih semua peserta tersimpan yang masih ada di daftar pegawai.
        if (_isEditing && _pegawaiIds.isEmpty) {
          _pegawaiIds.addAll(widget.jadwal!.pegawaiIds);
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

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _tanggal,
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      helpText: 'Tanggal kegiatan',
    );

    if (picked != null) {
      setState(() => _tanggal = picked);
    }
  }

  Future<void> _pickTime() async {
    final picked = await showTimePicker(
      context: context,
      initialTime: _jam ?? const TimeOfDay(hour: 8, minute: 0),
      helpText: 'Jam kegiatan (opsional)',
    );

    if (picked != null) {
      setState(() => _jam = picked);
    }
  }

  Future<void> _pickPegawai() async {
    final selected = await showModalBottomSheet<Set<int>>(
      context: context,
      isScrollControlled: true,
      builder: (sheetContext) => _PegawaiPickerSheet(
        pegawais: _meta.pegawais,
        initial: _pegawaiIds,
      ),
    );

    if (selected != null) {
      setState(() {
        _pegawaiIds
          ..clear()
          ..addAll(selected);
      });
    }
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    if (_pegawaiIds.isEmpty) {
      setState(() {
        _errors = <String, List<String>>{
          'pegawai_ids': <String>['Pilih minimal satu pegawai.'],
        };
      });
      return;
    }

    FocusScope.of(context).unfocus();

    final messenger = ScaffoldMessenger.of(context);
    final navigator = Navigator.of(context);
    final repository = AppScope.of(context).jadwal;

    setState(() {
      _saving = true;
      _errors = <String, List<String>>{};
      _error = null;
    });

    final payload = <String, dynamic>{
      'acara': _acaraController.text.trim(),
      'tanggal_kegiatan': toApiDate(_tanggal),
      'jam': _jam == null ? null : toApiTime(_jam!.hour, _jam!.minute),
      'tempat': _tempatController.text.trim(),
      'pegawai_ids': _pegawaiIds.toList(),
    };

    try {
      final jadwal = _isEditing
          ? await repository.update(widget.jadwal!.id, payload)
          : await repository.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            'Jadwal "${jadwal.acara}" berhasil '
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
        title: Text(_isEditing ? 'Ubah Jadwal' : 'Tambah Jadwal'),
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
                      controller: _acaraController,
                      label: 'Nama acara',
                      field: 'acara',
                      hint: 'Contoh: Rapat koordinasi',
                      icon: Icons.event_note_rounded,
                      required: true,
                    ),
                    _dateField(theme),
                    Padding(
                      padding: const EdgeInsets.only(bottom: 12),
                      child: Row(
                        children: <Widget>[
                          Expanded(
                            child: InkWell(
                              onTap: _pickTime,
                              borderRadius: BorderRadius.circular(14),
                              child: InputDecorator(
                                decoration: InputDecoration(
                                  labelText: 'Jam (opsional)',
                                  prefixIcon: const Icon(
                                    Icons.schedule_rounded,
                                    size: 19,
                                  ),
                                  errorText: _firstError('jam'),
                                ),
                                child: Text(
                                  _jam == null
                                      ? 'Belum diatur'
                                      : toApiTime(_jam!.hour, _jam!.minute),
                                  style: theme.textTheme.bodyLarge,
                                ),
                              ),
                            ),
                          ),
                          if (_jam != null) ...<Widget>[
                            const SizedBox(width: 6),
                            IconButton(
                              tooltip: 'Hapus jam',
                              onPressed: () => setState(() => _jam = null),
                              icon: const Icon(Icons.clear_rounded),
                            ),
                          ],
                        ],
                      ),
                    ),
                    _textField(
                      controller: _tempatController,
                      label: 'Tempat',
                      field: 'tempat',
                      hint: 'Ruang rapat / lokasi',
                      icon: Icons.place_outlined,
                      required: true,
                    ),
                    _pegawaiField(theme),
                  ],
                ),
              ),
              if (!_meta.notifyEnabled) ...<Widget>[
                const SizedBox(height: 12),
                AppCard(
                  color: theme.colorScheme.error.withOpacity(0.04),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      Icon(
                        Icons.notifications_off_outlined,
                        size: 18,
                        color: theme.colorScheme.error,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Notifikasi WhatsApp sedang tidak aktif di server. '
                          'Jadwal tetap tersimpan, tetapi pesan undangan tidak '
                          'dikirim ke pegawai.',
                          style: theme.textTheme.bodySmall,
                        ),
                      ),
                    ],
                  ),
                ),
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
          label: Text(_saving ? 'Menyimpan…' : 'Simpan jadwal'),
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
            labelText: 'Tanggal kegiatan',
            prefixIcon: const Icon(Icons.event_rounded, size: 19),
            suffixIcon: const Icon(Icons.expand_more_rounded, size: 20),
            errorText: _firstError('tanggal_kegiatan'),
          ),
          child: Text(
            formatTanggalLengkap(_tanggal),
            style: theme.textTheme.bodyLarge,
          ),
        ),
      ),
    );
  }

  Widget _pegawaiField(ThemeData theme) {
    final selected = _meta.pegawais
        .where((pegawai) => _pegawaiIds.contains(pegawai.id))
        .toList();

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Text(
            'Pegawai peserta (${_pegawaiIds.length} dipilih)',
            style: theme.textTheme.titleSmall,
          ),
        ),
        if (_loadingMeta)
          Text('Memuat daftar pegawai…', style: theme.textTheme.bodySmall)
        else if (_meta.pegawais.isEmpty)
          Text(
            'Belum ada data pegawai. Tambahkan pegawai melalui menu '
            'Pegawai terlebih dahulu.',
            style: theme.textTheme.bodySmall,
          )
        else ...<Widget>[
          if (selected.isNotEmpty)
            Wrap(
              spacing: 6,
              runSpacing: 6,
              children: selected
                  .map(
                    (pegawai) => Chip(
                      label: Text(
                        pegawai.nama,
                        overflow: TextOverflow.ellipsis,
                      ),
                    ),
                  )
                  .toList(),
            ),
          const SizedBox(height: 8),
          OutlinedButton.icon(
            onPressed: _pickPegawai,
            icon: const Icon(Icons.groups_outlined, size: 18),
            label: const Text('Pilih pegawai'),
          ),
        ],
        if (_firstError('pegawai_ids') != null)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              _firstError('pegawai_ids')!,
              style: TextStyle(color: theme.colorScheme.error, fontSize: 12),
            ),
          ),
      ],
    );
  }
}

/// Lembar pemilihan pegawai peserta dengan pencarian.
class _PegawaiPickerSheet extends StatefulWidget {
  const _PegawaiPickerSheet({required this.pegawais, required this.initial});

  final List<JadwalPegawai> pegawais;
  final Set<int> initial;

  @override
  State<_PegawaiPickerSheet> createState() => _PegawaiPickerSheetState();
}

class _PegawaiPickerSheetState extends State<_PegawaiPickerSheet> {
  final TextEditingController _searchController = TextEditingController();
  late final Set<int> _selected = <int>{...widget.initial};
  String _query = '';

  @override
  void dispose() {
    _searchController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final query = _query.trim().toLowerCase();
    final filtered = widget.pegawais.where((pegawai) {
      if (query.isEmpty) {
        return true;
      }
      final haystack = <String?>[
        pegawai.nama,
        pegawai.nip,
        pegawai.jabatan,
        pegawai.bidangLabel,
        pegawai.bidang,
      ].whereType<String>().join(' ').toLowerCase();
      return haystack.contains(query);
    }).toList();

    return Padding(
      padding: EdgeInsets.only(
        bottom: MediaQuery.of(context).viewInsets.bottom,
      ),
      child: SafeArea(
        child: SizedBox(
          height: MediaQuery.of(context).size.height * 0.78,
          child: Column(
            children: <Widget>[
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 14, 16, 8),
                child: Row(
                  children: <Widget>[
                    Expanded(
                      child: Text(
                        'Pilih pegawai (${_selected.length})',
                        style: theme.textTheme.titleMedium,
                      ),
                    ),
                    TextButton(
                      onPressed: () => Navigator.of(context).pop(_selected),
                      child: const Text('Selesai'),
                    ),
                  ],
                ),
              ),
              Padding(
                padding: const EdgeInsets.symmetric(horizontal: 16),
                child: TextField(
                  controller: _searchController,
                  decoration: const InputDecoration(
                    hintText: 'Cari nama, NIP, atau bidang…',
                    prefixIcon: Icon(Icons.search_rounded),
                  ),
                  onChanged: (value) => setState(() => _query = value),
                ),
              ),
              const SizedBox(height: 8),
              Expanded(
                child: filtered.isEmpty
                    ? Center(
                        child: Text(
                          'Pegawai tidak ditemukan.',
                          style: theme.textTheme.bodySmall,
                        ),
                      )
                    : ListView.builder(
                        itemCount: filtered.length,
                        itemBuilder: (context, index) {
                          final pegawai = filtered[index];
                          return CheckboxListTile(
                            value: _selected.contains(pegawai.id),
                            title: Text(pegawai.nama),
                            subtitle: Text(
                              <String>[
                                if (pegawai.nip != null) 'NIP ${pegawai.nip}',
                                if (pegawai.label != null) pegawai.label!,
                              ].join(' · '),
                              maxLines: 2,
                              overflow: TextOverflow.ellipsis,
                            ),
                            onChanged: (checked) {
                              setState(() {
                                if (checked == true) {
                                  _selected.add(pegawai.id);
                                } else {
                                  _selected.remove(pegawai.id);
                                }
                              });
                            },
                          );
                        },
                      ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
