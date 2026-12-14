import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/api/api_exception.dart';
import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/utils/formatters.dart';
import '../../core/widgets/app_card.dart';
import '../../models/agenda.dart';
import '../../models/app_meta.dart';

/// Formulir agenda kegiatan / peminjaman ruangan & kendaraan.
class AgendaFormScreen extends StatefulWidget {
  const AgendaFormScreen({super.key, this.agenda});

  final Agenda? agenda;

  @override
  State<AgendaFormScreen> createState() => _AgendaFormScreenState();
}

class _AgendaFormScreenState extends State<AgendaFormScreen> {
  final GlobalKey<FormState> _formKey = GlobalKey<FormState>();

  late final TextEditingController _picController;
  late final TextEditingController _participantsController;
  late final TextEditingController _jumlahController;
  late final TextEditingController _customPlaceController;
  late final TextEditingController _tujuanController;
  late final TextEditingController _keteranganController;

  late DateTime _date;
  late String _jenis;
  late TimeOfDay _jamMulai;
  late TimeOfDay _jamSelesai;

  String? _placeOption;
  String? _status;
  DateTime? _tanggalKembali;
  AppMeta _meta = AppMeta.empty;
  List<AgendaBooking> _bookings = <AgendaBooking>[];
  bool _loadingAvailability = false;
  bool _saving = false;
  Map<String, List<String>> _errors = <String, List<String>>{};
  String? _error;

  bool get _isEditing => widget.agenda != null;

  List<String> get _placeOptions {
    if (_jenis == 'ruangan') {
      return _meta.ruangan;
    }
    if (_jenis == 'kendaraan') {
      return _meta.kendaraan;
    }
    return const <String>[];
  }

  @override
  void initState() {
    super.initState();

    final agenda = widget.agenda;
    _date = agenda?.date ?? DateTime.now();
    _jenis = agenda?.jenisPinjaman ?? 'ruangan';
    _status = agenda?.status ?? 'dipinjam';
    _tanggalKembali = agenda?.tanggalKembali;
    _jamMulai = parseJam(agenda?.jamMulai) ??
        const TimeOfDay(hour: 8, minute: 0);
    _jamSelesai = parseJam(agenda?.jamSelesai) ??
        const TimeOfDay(hour: 9, minute: 0);

    _picController = TextEditingController(
      text: agenda?.personInCharge ?? '',
    );
    _participantsController = TextEditingController(
      text: agenda?.participants ?? '',
    );
    _jumlahController = TextEditingController(
      text: agenda?.jumlahPeserta?.toString() ?? '',
    );
    _tujuanController = TextEditingController(text: agenda?.tujuan ?? '');
    _keteranganController = TextEditingController(
      text: agenda?.keterangan ?? '',
    );
    _customPlaceController = TextEditingController();

    WidgetsBinding.instance.addPostFrameCallback((_) async {
      if (!mounted) {
        return;
      }
      await _loadMeta();
      if (!mounted) {
        return;
      }
      await _loadAvailability();
    });
  }

  @override
  void dispose() {
    _picController.dispose();
    _participantsController.dispose();
    _jumlahController.dispose();
    _customPlaceController.dispose();
    _tujuanController.dispose();
    _keteranganController.dispose();
    super.dispose();
  }

  Future<void> _loadMeta() async {
    final meta = await AppScope.of(context).meta.fetch();
    if (!mounted) {
      return;
    }

    setState(() {
      _meta = meta;
      _resolvePlaceOption();
    });
  }

  /// Tentukan pilihan tempat awal (termasuk opsi "Lainnya").
  void _resolvePlaceOption() {
    final place = widget.agenda?.place;
    final options = _placeOptions;

    if (place == null) {
      _placeOption = options.isEmpty ? _meta.opsiLainnya : options.first;
      return;
    }

    if (options.contains(place)) {
      _placeOption = place;
      return;
    }

    if (_jenis == 'kendaraan' && place == _meta.opsiLainnya) {
      _placeOption = _meta.opsiLainnya;
      return;
    }

    if (_jenis == 'ruangan') {
      _placeOption = _meta.opsiLainnya;
      _customPlaceController.text = place;
      return;
    }

    _placeOption = null;
    _customPlaceController.text = place;
  }

  Future<void> _loadAvailability() async {
    if (_jenis == 'lainnya') {
      setState(() => _bookings = <AgendaBooking>[]);
      return;
    }

    setState(() => _loadingAvailability = true);

    try {
      final bookings = await AppScope.of(context).agenda.availability(
            tanggal: toApiDate(_date),
            jenis: _jenis,
            kecuali: widget.agenda?.id,
          );

      if (!mounted) {
        return;
      }
      setState(() {
        _bookings = bookings;
        _loadingAvailability = false;
      });
    } catch (_) {
      if (!mounted) {
        return;
      }
      setState(() {
        _bookings = <AgendaBooking>[];
        _loadingAvailability = false;
      });
    }
  }

  Future<void> _pickDate() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _date,
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      helpText: 'Tanggal agenda',
    );

    if (picked == null) {
      return;
    }

    setState(() => _date = picked);
    await _loadAvailability();
  }

  Future<void> _pickTime({required bool start}) async {
    final picked = await showTimePicker(
      context: context,
      initialTime: start ? _jamMulai : _jamSelesai,
      helpText: start ? 'Jam mulai' : 'Jam selesai',
    );

    if (picked == null) {
      return;
    }

    setState(() {
      if (start) {
        _jamMulai = picked;
      } else {
        _jamSelesai = picked;
      }
    });
  }

  Future<void> _pickTanggalKembali() async {
    final picked = await showDatePicker(
      context: context,
      initialDate: _tanggalKembali ?? DateTime.now(),
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      helpText: 'Tanggal kendaraan kembali',
    );

    if (picked == null) {
      return;
    }

    setState(() => _tanggalKembali = picked);
  }

  void _snack(String message) {
    ScaffoldMessenger.of(context).showSnackBar(
      SnackBar(content: Text(message)),
    );
  }

  String _resolvedPlace() {
    if (_jenis == 'lainnya') {
      return _customPlaceController.text.trim();
    }

    if (_placeOption == _meta.opsiLainnya) {
      return _jenis == 'ruangan'
          ? _customPlaceController.text.trim()
          : _meta.opsiLainnya;
    }

    return _placeOption ?? '';
  }

  int _minutesOf(TimeOfDay time) => time.hour * 60 + time.minute;

  String? _firstError(String field) {
    final list = _errors[field];
    if (list == null || list.isEmpty) {
      return null;
    }
    return list.first;
  }

  Future<void> _submit() async {
    if (!(_formKey.currentState?.validate() ?? false)) {
      return;
    }

    final isAdmin = AppScope.of(context).session.user?.isAdmin ?? false;
    final place = _resolvedPlace();
    if (place.isEmpty) {
      _snack('Tempat wajib diisi.');
      return;
    }

    if (_jenis == 'kendaraan' && _tujuanController.text.trim().isEmpty) {
      _snack('Tujuan wajib diisi bila memilih kendaraan.');
      return;
    }

    if (isAdmin &&
        _jenis == 'kendaraan' &&
        _status == 'tersedia' &&
        _tanggalKembali == null) {
      _snack('Tanggal kembali wajib diisi bila kendaraan berstatus Tersedia.');
      return;
    }

    if (_jenis == 'ruangan' &&
        _minutesOf(_jamSelesai) <= _minutesOf(_jamMulai)) {
      _snack('Jam selesai harus setelah jam mulai.');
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
      'date': toApiDate(_date),
      'jenis_pinjaman': _jenis,
      'place': place,
      'jam_mulai': _jenis == 'ruangan'
          ? toApiTime(_jamMulai.hour, _jamMulai.minute)
          : null,
      'jam_selesai': _jenis == 'ruangan'
          ? toApiTime(_jamSelesai.hour, _jamSelesai.minute)
          : null,
      'tujuan': _jenis == 'kendaraan'
          ? _tujuanController.text.trim()
          : null,
      'status': _jenis == 'kendaraan' ? (_status ?? 'dipinjam') : null,
      'tanggal_kembali': _jenis == 'kendaraan' &&
              _status == 'tersedia' &&
              _tanggalKembali != null
          ? toApiDate(_tanggalKembali!)
          : null,
      'keterangan': _jenis == 'kendaraan' &&
              _placeOption == _meta.opsiLainnya
          ? _keteranganController.text.trim()
          : null,
      'person_in_charge': _picController.text.trim(),
      'participants': _participantsController.text.trim(),
      'jumlah_peserta': int.tryParse(_jumlahController.text.trim()),
    };

    try {
      final agenda = _isEditing
          ? await services.agenda.update(widget.agenda!.id, payload)
          : await services.agenda.create(payload);

      messenger.showSnackBar(
        SnackBar(
          content: Text(
            _isEditing
                ? 'Agenda ${agenda.dateLabel} berhasil diperbarui.'
                : 'Agenda ${agenda.dateLabel} berhasil ditambahkan.',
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

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isAdmin = AppScope.of(context).session.user?.isAdmin ?? false;

    return Scaffold(
      appBar: AppBar(
        title: Text(_isEditing ? 'Ubah Agenda' : 'Tambah Agenda'),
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
                    _dateField(theme),
                    const SizedBox(height: 14),
                    _jenisField(theme),
                    const SizedBox(height: 14),
                    _placeField(theme),
                    if (_jenis == 'ruangan') ...<Widget>[
                      const SizedBox(height: 14),
                      Row(
                        children: <Widget>[
                          Expanded(
                            child: _timeField(
                              theme,
                              label: 'Jam mulai',
                              field: 'jam_mulai',
                              time: _jamMulai,
                              onTap: () => _pickTime(start: true),
                            ),
                          ),
                          const SizedBox(width: 10),
                          Expanded(
                            child: _timeField(
                              theme,
                              label: 'Jam selesai',
                              field: 'jam_selesai',
                              time: _jamSelesai,
                              onTap: () => _pickTime(start: false),
                            ),
                          ),
                        ],
                      ),
                    ],
                    if (_jenis == 'kendaraan') ...<Widget>[
                      const SizedBox(height: 14),
                      _textField(
                        controller: _tujuanController,
                        label: 'Tujuan',
                        field: 'tujuan',
                        hint: 'Tujuan pemakaian kendaraan',
                        icon: Icons.flag_outlined,
                      ),
                      if (isAdmin) ...<Widget>[
                        _statusField(theme),
                        if (_status == 'tersedia') _tanggalKembaliField(theme),
                      ],
                    ],
                    const SizedBox(height: 14),
                    _textField(
                      controller: _picController,
                      label: 'Penanggung jawab',
                      field: 'person_in_charge',
                      icon: Icons.person_outline_rounded,
                    ),
                    _textField(
                      controller: _participantsController,
                      label: 'Kegiatan',
                      field: 'participants',
                      icon: Icons.event_note_rounded,
                      maxLines: 2,
                    ),
                    _textField(
                      controller: _jumlahController,
                      label: 'Jumlah peserta',
                      field: 'jumlah_peserta',
                      icon: Icons.groups_outlined,
                      keyboardType: TextInputType.number,
                      inputFormatters: <TextInputFormatter>[
                        FilteringTextInputFormatter.digitsOnly,
                      ],
                      required: false,
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              if (!isAdmin)
                Container(
                  margin: const EdgeInsets.only(bottom: 12),
                  padding: const EdgeInsets.all(12),
                  decoration: BoxDecoration(
                    color: AppColors.amber50,
                    borderRadius: BorderRadius.circular(12),
                    border: Border.all(color: AppColors.amber200),
                  ),
                  child: Row(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: <Widget>[
                      const Icon(
                        Icons.hourglass_top_rounded,
                        size: 18,
                        color: AppColors.amber600,
                      ),
                      const SizedBox(width: 8),
                      Expanded(
                        child: Text(
                          'Akun bidang hanya mengajukan peminjaman. '
                          'Administrator akan menyetujui atau menolak '
                          'permintaan ini.',
                          style: theme.textTheme.bodySmall?.copyWith(
                            color: AppColors.amber600,
                          ),
                        ),
                      ),
                    ],
                  ),
                ),
              _availabilityCard(theme),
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
          label: Text(_saving ? 'Menyimpan…' : 'Simpan agenda'),
        ),
      ),
    );
  }

  Widget _dateField(ThemeData theme) {
    return InkWell(
      onTap: _pickDate,
      borderRadius: BorderRadius.circular(14),
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: 'Tanggal',
          prefixIcon: const Icon(Icons.event_rounded, size: 19),
          suffixIcon: const Icon(Icons.expand_more_rounded, size: 20),
          errorText: _firstError('date'),
        ),
        child: Text(
          formatTanggalLengkap(_date),
          style: theme.textTheme.bodyLarge,
        ),
      ),
    );
  }

  void _onJenisChanged(String jenis) {
    setState(() {
      _jenis = jenis;
      final options = _placeOptions;
      _placeOption = options.isEmpty ? null : options.first;
      _customPlaceController.clear();
    });
    _loadAvailability();
  }

  Widget _jenisField(ThemeData theme) {
    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Text('Jenis pinjaman', style: theme.textTheme.titleSmall),
        ),
        Wrap(
          spacing: 8,
          runSpacing: 8,
          children: _meta.jenisPinjaman.map((option) {
            return ChoiceChip(
              label: Text(option.label),
              selected: _jenis == option.value,
              onSelected: (_) => _onJenisChanged(option.value),
            );
          }).toList(),
        ),
        if (_firstError('jenis_pinjaman') != null)
          Padding(
            padding: const EdgeInsets.only(top: 6),
            child: Text(
              _firstError('jenis_pinjaman')!,
              style: TextStyle(
                color: theme.colorScheme.error,
                fontSize: 12,
              ),
            ),
          ),
      ],
    );
  }

  Widget _placeField(ThemeData theme) {
    if (_jenis == 'lainnya') {
      return _textField(
        controller: _customPlaceController,
        label: 'Nama tempat',
        field: 'place',
        hint: 'Nama ruangan / tempat lain',
        icon: Icons.place_outlined,
      );
    }

    final options = <String>[..._placeOptions, _meta.opsiLainnya];
    final value =
        options.contains(_placeOption) ? _placeOption : options.first;

    return Column(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: <Widget>[
        DropdownButtonFormField<String>(
          value: value,
          isExpanded: true,
          decoration: InputDecoration(
            labelText: _jenis == 'kendaraan' ? 'Kendaraan' : 'Ruangan',
            prefixIcon: Icon(
              _jenis == 'kendaraan'
                  ? Icons.directions_car_outlined
                  : Icons.meeting_room_outlined,
              size: 19,
            ),
            errorText: _firstError('place'),
          ),
          items: options
              .map(
                (option) => DropdownMenuItem<String>(
                  value: option,
                  child: Text(option),
                ),
              )
              .toList(),
          onChanged: (selected) {
            if (selected == null) {
              return;
            }
            setState(() => _placeOption = selected);
          },
        ),
        if (_placeOption == _meta.opsiLainnya) ...<Widget>[
          const SizedBox(height: 12),
          if (_jenis == 'ruangan')
            _textField(
              controller: _customPlaceController,
              label: 'Nama ruangan',
              field: 'place',
              icon: Icons.meeting_room_outlined,
            )
          else
            _textField(
              controller: _keteranganController,
              label: 'Nama / keterangan kendaraan',
              field: 'keterangan',
              icon: Icons.directions_car_outlined,
            ),
        ],
      ],
    );
  }

  Widget _timeField(
    ThemeData theme, {
    required String label,
    required String field,
    required TimeOfDay time,
    required VoidCallback onTap,
  }) {
    return InkWell(
      onTap: onTap,
      borderRadius: BorderRadius.circular(14),
      child: InputDecorator(
        decoration: InputDecoration(
          labelText: label,
          prefixIcon: const Icon(Icons.schedule_rounded, size: 19),
          errorText: _firstError(field),
        ),
        child: Text(
          toApiTime(time.hour, time.minute),
          style: theme.textTheme.bodyLarge,
        ),
      ),
    );
  }

  Widget _statusField(ThemeData theme) {
    final options = _meta.statusPinjaman;
    final value = options.any((option) => option.value == _status)
        ? _status
        : (options.isEmpty ? null : options.first.value);

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: DropdownButtonFormField<String>(
        value: value,
        isExpanded: true,
        decoration: const InputDecoration(
          labelText: 'Status kendaraan',
          prefixIcon: Icon(Icons.verified_outlined, size: 19),
        ),
        items: options
            .map(
              (option) => DropdownMenuItem<String>(
                value: option.value,
                child: Text(option.label),
              ),
            )
            .toList(),
        onChanged: (selected) {
          setState(() {
            _status = selected;

            // Tanggal kembali otomatis disiapkan saat kendaraan tersedia.
            if (_status == 'tersedia' && _tanggalKembali == null) {
              _tanggalKembali = DateTime.now();
            }
          });
        },
      ),
    );
  }

  Widget _tanggalKembaliField(ThemeData theme) {
    final tanggal = _tanggalKembali;

    return Padding(
      padding: const EdgeInsets.only(bottom: 12),
      child: InkWell(
        onTap: _pickTanggalKembali,
        borderRadius: BorderRadius.circular(14),
        child: InputDecorator(
          decoration: const InputDecoration(
            labelText: 'Tanggal kembali',
            prefixIcon: Icon(Icons.assignment_return_outlined, size: 19),
            suffixIcon: Icon(Icons.expand_more_rounded, size: 20),
          ),
          child: Text(
            tanggal == null ? 'Pilih tanggal kembali' : formatTanggal(tanggal),
            style: theme.textTheme.bodyLarge?.copyWith(
              color: tanggal == null ? theme.hintColor : null,
            ),
          ),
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
    bool required = true,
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
          if (required && (value == null || value.trim().isEmpty)) {
            return '$label wajib diisi.';
          }
          return null;
        },
      ),
    );
  }

  Widget _availabilityCard(ThemeData theme) {
    if (_jenis == 'lainnya') {
      return const SizedBox.shrink();
    }

    final label = _jenis == 'kendaraan' ? 'kendaraan' : 'ruangan';

    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          Row(
            children: <Widget>[
              Icon(
                Icons.event_available_outlined,
                size: 18,
                color: theme.colorScheme.onSurfaceVariant,
              ),
              const SizedBox(width: 8),
              Expanded(
                child: Text(
                  'Pemakaian $label pada ${formatTanggal(_date)}',
                  style: theme.textTheme.titleSmall,
                ),
              ),
            ],
          ),
          const SizedBox(height: 10),
          if (_loadingAvailability)
            const Padding(
              padding: EdgeInsets.symmetric(vertical: 4),
              child: SizedBox(
                width: 20,
                height: 20,
                child: CircularProgressIndicator(strokeWidth: 2),
              ),
            ),
          if (!_loadingAvailability && _bookings.isEmpty)
            Text(
              'Tidak ada pemakaian lain pada tanggal ini.',
              style: theme.textTheme.bodySmall,
            ),
          if (!_loadingAvailability)
            ..._bookings.map(
              (booking) => Padding(
                padding: const EdgeInsets.only(bottom: 8),
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Icon(
                        Icons.circle,
                        size: 7,
                        color: theme.colorScheme.primary,
                      ),
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: <Widget>[
                          Text(
                            '${booking.place} · ${booking.jamRange}',
                            style: theme.textTheme.bodySmall,
                          ),
                          Text(
                            booking.acara,
                            maxLines: 1,
                            overflow: TextOverflow.ellipsis,
                            style: theme.textTheme.bodySmall,
                          ),
                        ],
                      ),
                    ),
                  ],
                ),
              ),
            ),
        ],
      ),
    );
  }
}



