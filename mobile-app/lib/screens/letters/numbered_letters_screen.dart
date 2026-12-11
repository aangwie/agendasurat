import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../models/numbered_letter.dart';
import 'numbered_letter_detail_screen.dart';
import 'numbered_letter_form_screen.dart';
import 'widgets/numbered_letter_tile.dart';

/// Daftar arsip surat bernomor (surat keluar / tugas / SK Kadis).
class NumberedLettersScreen extends StatefulWidget {
  const NumberedLettersScreen({super.key, required this.module});

  final LetterModule module;

  @override
  State<NumberedLettersScreen> createState() => _NumberedLettersScreenState();
}

class _NumberedLettersScreenState extends State<NumberedLettersScreen> {
  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();

  final List<NumberedLetter> _items = <NumberedLetter>[];

  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;
  int _total = 0;
  int _totalThisYear = 0;
  bool _canManage = false;
  Timer? _debounce;

  @override
  void initState() {
    super.initState();
    _scrollController.addListener(_onScroll);
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (mounted) {
        _load(reset: true);
        _loadMeta();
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
      final result = await AppScope.of(context).numbered(widget.module).fetch(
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
        _page = result.meta.currentPage;
        _hasMore = result.meta.hasMore;
        _total = result.total;
        _totalThisYear = result.totalThisYear;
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

  Future<void> _loadMeta() async {
    try {
      final meta = await AppScope.of(context).numbered(widget.module).meta();
      if (!mounted) {
        return;
      }
      setState(() => _canManage = meta.canManage);
    } catch (_) {
      // Abaikan: tombol tambah cukup disembunyikan bila opsi gagal dimuat.
    }
  }

  Future<void> _create() async {
    final created = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => NumberedLetterFormScreen(module: widget.module),
      ),
    );

    if (created == true) {
      await _load(reset: true);
      _loadMeta();
    }
  }

  Future<void> _openDetail(NumberedLetter letter) async {
    final changed = await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => NumberedLetterDetailScreen(
          module: widget.module,
          letter: letter,
        ),
      ),
    );

    if (changed == true) {
      await _load(reset: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(widget.module.title),
        actions: <Widget>[
          IconButton(
            tooltip: 'Segarkan',
            onPressed: () => _load(reset: true),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      body: SafeArea(
        child: Column(
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 10),
              child: Column(
                children: <Widget>[
                  SearchField(
                    controller: _searchController,
                    hint: 'Cari nomor surat, perihal, bidang…',
                    onChanged: _onSearchChanged,
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          '${widget.module.description} · '
                          '$_totalThisYear tahun ini',
                          style: theme.textTheme.bodySmall,
                        ),
                      ),
                      Text('Total $_total', style: theme.textTheme.labelMedium),
                    ],
                  ),
                ],
              ),
            ),
            Expanded(child: _buildBody()),
          ],
        ),
      ),
      floatingActionButton: _canManage
          ? FloatingActionButton.extended(
              onPressed: _create,
              icon: const Icon(Icons.add_rounded),
              label: const Text('Tambah'),
            )
          : null,
    );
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
          children: <Widget>[
            const SizedBox(height: 60),
            EmptyState(
              title: 'Belum ada ${widget.module.title.toLowerCase()}',
              message: 'Arsip surat akan tampil di sini setelah dicatat '
                  'melalui aplikasi web.',
              icon: Icons.folder_open_rounded,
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
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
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
          return NumberedLetterTile(
            letter: letter,
            onTap: () => _openDetail(letter),
          );
        },
      ),
    );
  }
}
