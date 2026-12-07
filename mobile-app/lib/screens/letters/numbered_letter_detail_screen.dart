import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../core/widgets/section_header.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/numbered_letter.dart';

/// Rincian arsip surat bernomor.
class NumberedLetterDetailScreen extends StatefulWidget {
  const NumberedLetterDetailScreen({
    super.key,
    required this.module,
    required this.letter,
  });

  final LetterModule module;
  final NumberedLetter letter;

  @override
  State<NumberedLetterDetailScreen> createState() =>
      _NumberedLetterDetailScreenState();
}

class _NumberedLetterDetailScreenState
    extends State<NumberedLetterDetailScreen> {
  NumberedLetter? _detail;
  bool _loading = true;
  String? _error;

  NumberedLetter get _letter => _detail ?? widget.letter;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _load();
      }
    });
  }

  Future<void> _load() async {
    try {
      final letter = await AppScope.of(context)
          .numbered(widget.module)
          .find(_letter.id);

      if (!mounted) {
        return;
      }

      setState(() {
        _detail = letter;
        _loading = false;
        _error = null;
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

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(widget.module.title)),
      body: SafeArea(
        child: RefreshIndicator(
          onRefresh: _load,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
            children: <Widget>[
              if (_error != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 10),
                  child: ErrorView(
                    message: _error!,
                    onRetry: _load,
                    compact: true,
                  ),
                ),
              if (_loading)
                const Padding(
                  padding: EdgeInsets.symmetric(vertical: 12),
                  child: LinearProgressIndicator(),
                ),
              AppCard(
                padding: const EdgeInsets.all(16),
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Row(
                      children: <Widget>[
                        StatusBadge(
                          label: _letter.monthLabel,
                          color: AppColors.navy900,
                        ),
                        const SizedBox(width: 6),
                        StatusBadge(
                          label: 'Tahun ${_letter.year}',
                          color: AppColors.zinc500,
                        ),
                      ],
                    ),
                    const SizedBox(height: 12),
                    SelectableText(
                      _letter.letterNumber,
                      style: theme.textTheme.titleLarge,
                    ),
                    const SizedBox(height: 8),
                    Text(_letter.subject, style: theme.textTheme.bodyLarge),
                  ],
                ),
              ),
              const SizedBox(height: 12),
              _infoCard(context),
              const SizedBox(height: 12),
              AppCard(
                child: Row(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: <Widget>[
                    Icon(
                      Icons.info_outline_rounded,
                      size: 18,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 8),
                    Expanded(
                      child: Text(
                        'Arsip ${widget.module.title} bersifat baca saja di '
                        'aplikasi ini. Pencatatan dan perubahan dilakukan '
                        'melalui aplikasi web.',
                        style: theme.textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }

  Widget _infoCard(BuildContext context) {
    return AppCard(
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: <Widget>[
          const SectionHeader(title: 'Informasi Surat'),
          const SizedBox(height: 6),
          InfoRow(
            label: 'Perihal',
            value: _letter.subject,
            icon: Icons.subject_rounded,
          ),
          InfoRow(
            label: 'Bidang',
            value: _letter.bidang,
            icon: Icons.apartment_rounded,
          ),
          InfoRow(
            label: 'Tanggal surat',
            value: _letter.letterDateLabel,
            icon: Icons.event_rounded,
          ),
          InfoRow(
            label: 'Bulan arsip',
            value: _letter.monthLabel,
            icon: Icons.calendar_view_month_rounded,
          ),
          if (_letter.code != null)
            InfoRow(
              label: 'Kode arsip',
              value: '${_letter.code}${_letter.subCode ?? ''}',
              icon: Icons.tag_rounded,
            ),
          if (_letter.kodeBidang != null)
            InfoRow(
              label: 'Kode bidang',
              value: _letter.kodeBidang!,
              icon: Icons.pin_outlined,
            ),
          if (_letter.letterPrefix != null)
            InfoRow(
              label: 'Kode klasifikasi',
              value: _letter.letterPrefix!,
              icon: Icons.folder_outlined,
            ),
          if (_letter.createdBy != null)
            InfoRow(
              label: 'Dicatat oleh',
              value: _letter.createdBy!,
              icon: Icons.person_outline_rounded,
            ),
        ],
      ),
    );
  }
}
