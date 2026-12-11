import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../models/incoming_letter.dart';
import '../../repositories/letter_repository.dart';
import 'incoming_letter_detail_screen.dart';
import 'incoming_letter_form_screen.dart';
import 'widgets/incoming_letter_tile.dart';

/// Daftar surat masuk dengan pencarian, filter tahun, dan muat bertahap.
class IncomingLettersScreen extends StatefulWidget {
  const IncomingLettersScreen({super.key});

  @override
  State<IncomingLettersScreen> createState() => _IncomingLettersScreenState();
}

class _IncomingLettersScreenState extends State<IncomingLettersScreen> {
  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();

  final List<IncomingLetter> _items = <IncomingLetter>[];
  IncomingFilters _filters = IncomingFilters.empty;

  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;
  int? _year;
  Timer? _debounce;

  IncomingLetterRepository get _repository => AppScope.of(context).incoming;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _load(reset: true);
      }
    });
  }

  @override
  void dispose() {
    _debounce?.cancel();
    _scrollController.removeListener(_onScroll);
    _scrollController.dispose();
    _searchController.dispose();
    super.dispose();
  }

  void _onScroll() {
    if (!_scrollController.hasClients) {
      return;
    }
    final position = _scrollController.position;
    if (position.pixels >= position.maxScrollExtent - 320) {
      _loadMore();
    }
  }

  void _onSearchChanged(String value) {
    _debounce?.cancel();
    _debounce = Timer(const Duration(milliseconds: 450), () {
      _load(reset: true);
    });
  }

  Future<void> _load({required bool reset}) async {
    if (reset) {
      setState(() {
        _loading = true;
        _error = null;
        _page = 1;
      });
    }

    try {
      final result = await _repository.fetch(
        year: _year,
        search: _searchController.text.trim(),
        page: reset ? 1 : _page,
      );

      if (!mounted) {
        return;
      }

      setState(() {
        if (reset) {
          _items
            ..clear()
            ..addAll(result.items);
        } else {
          _items.addAll(result.items);
        }
        _filters = result.filters;
        _year = result.filters.year;
        _page = result.meta.currentPage;
        _hasMore = result.meta.hasMore;
        _loading = false;
        _loadingMore = false;
        _error = null;
      });
    } catch (error) {
      if (!mounted) {
        return;
      }
      setState(() {
        _loading = false;
        _loadingMore = false;
        _error = error.toString();
      });
    }
  }

  Future<void> _loadMore() async {
    if (_loading || _loadingMore || !_hasMore) {
      return;
    }
    setState(() => _loadingMore = true);
    _page += 1;
    await _load(reset: false);
  }

  Future<void> _openForm({IncomingLetter? letter}) async {
    await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => IncomingLetterFormScreen(
          letter: letter,
          suggestedAgendaNumber: _filters.suggestedAgendaNumber,
          year: _filters.year,
        ),
      ),
    );

    await _load(reset: true);
  }

  Future<void> _openDetail(IncomingLetter letter) async {
    await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => IncomingLetterDetailScreen(letter: letter),
      ),
    );

    await _load(reset: true);
  }

  Widget _buildBody() {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null && _items.isEmpty) {
      return ErrorView(
        message: _error!,
        onRetry: () => _load(reset: true),
      );
    }

    if (_items.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _load(reset: true),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const <Widget>[
            SizedBox(height: 60),
            EmptyState(
              title: 'Belum ada surat masuk',
              message: 'Surat yang dicatat pada tahun ini akan tampil di sini.',
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView.separated(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 96),
        itemCount: _items.length + 1,
        separatorBuilder: (_, __) => const SizedBox(height: 10),
        itemBuilder: (context, index) {
          if (index >= _items.length) {
            return _loadingMore
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 16),
                    child: Center(child: CircularProgressIndicator()),
                  )
                : const SizedBox(height: 8);
          }

          final letter = _items[index];
          return IncomingLetterTile(
            letter: letter,
            onTap: () => _openDetail(letter),
          );
        },
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final canManage = _filters.canManage;

    return Scaffold(
      appBar: AppBar(
        title: const Text('Surat Masuk'),
        actions: <Widget>[
          IconButton(
            tooltip: 'Segarkan',
            onPressed: () => _load(reset: true),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      floatingActionButton: canManage
          ? FloatingActionButton.extended(
              onPressed: () => _openForm(),
              icon: const Icon(Icons.add_rounded),
              label: const Text('Catat Surat'),
            )
          : null,
      body: SafeArea(
        child: Column(
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
              child: Column(
                children: <Widget>[
                  SearchField(
                    controller: _searchController,
                    hint: 'Cari nomor agenda, nomor surat, asal, perihal…',
                    onChanged: _onSearchChanged,
                  ),
                  const SizedBox(height: 10),
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: _YearFilter(
                          years: _filters.years,
                          selected: _year,
                          onChanged: (value) {
                            setState(() => _year = value);
                            _load(reset: true);
                          },
                        ),
                      ),
                      const SizedBox(width: 12),
                      Text(
                        '${_filters.totalYear} surat',
                        style: theme.textTheme.labelMedium,
                      ),
                    ],
                  ),
                ],
              ),
            ),
            if (!canManage)
              Padding(
                padding: const EdgeInsets.fromLTRB(16, 0, 16, 10),
                child: Row(
                  children: <Widget>[
                    Icon(
                      Icons.lock_outline_rounded,
                      size: 15,
                      color: theme.colorScheme.onSurfaceVariant,
                    ),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(
                        'Akun Anda hanya dapat membaca surat masuk.',
                        style: theme.textTheme.bodySmall,
                      ),
                    ),
                  ],
                ),
              ),
            Expanded(child: _buildBody()),
          ],
        ),
      ),
    );
  }
}

/// Pemilih tahun agenda surat masuk.
class _YearFilter extends StatelessWidget {
  const _YearFilter({
    required this.years,
    required this.selected,
    required this.onChanged,
  });

  final List<int> years;
  final int? selected;
  final ValueChanged<int> onChanged;

  @override
  Widget build(BuildContext context) {
    final options = years.isEmpty ? <int>[DateTime.now().year] : years;

    return DropdownButtonFormField<int>(
      value: options.contains(selected) ? selected : options.first,
      isExpanded: true,
      decoration: const InputDecoration(
        contentPadding: EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        prefixIcon: Icon(Icons.calendar_month_rounded, size: 19),
      ),
      items: options
          .map(
            (year) => DropdownMenuItem<int>(
              value: year,
              child: Text('Tahun $year'),
            ),
          )
          .toList(),
      onChanged: (value) {
        if (value != null) {
          onChanged(value);
        }
      },
    );
  }
}
