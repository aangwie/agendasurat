import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../models/classification.dart';

/// Klasifikasi surat Permendagri 83/2022 (Pemda & Kemendagri).
class ClassificationScreen extends StatefulWidget {
  const ClassificationScreen({super.key});

  @override
  State<ClassificationScreen> createState() => _ClassificationScreenState();
}

class _ClassificationScreenState extends State<ClassificationScreen> {
  static const Map<String, String> _scopes = <String, String>{
    'pemda': 'Pemerintah Daerah',
    'kemendagri': 'Kementerian Dalam Negeri',
  };

  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();

  final List<ClassificationRow> _items = <ClassificationRow>[];

  String _scope = 'pemda';
  Map<String, int> _counts = <String, int>{};
  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;
  int _total = 0;
  Timer? _debounce;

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
      final result = await AppScope.of(context).classification.fetch(
            scope: _scope,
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
        _counts = result.counts;
        _page = result.meta.currentPage;
        _hasMore = result.meta.hasMore;
        _total = result.meta.total;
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

  void _changeScope(String scope) {
    if (scope == _scope) {
      return;
    }
    setState(() => _scope = scope);
    _load(reset: true);
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(title: const Text('Klasifikasi Surat')),
      body: SafeArea(
        child: Column(
          children: <Widget>[
            Padding(
              padding: const EdgeInsets.fromLTRB(16, 4, 16, 8),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: _scopes.entries.map((entry) {
                      final count = _counts[entry.key];
                      return ChoiceChip(
                        label: Text(
                          count == null
                              ? entry.value
                              : '${entry.value} ($count)',
                        ),
                        selected: _scope == entry.key,
                        onSelected: (_) => _changeScope(entry.key),
                      );
                    }).toList(),
                  ),
                  const SizedBox(height: 10),
                  SearchField(
                    controller: _searchController,
                    hint: 'Cari kode atau nama klasifikasi…',
                    onChanged: _onSearchChanged,
                  ),
                  const SizedBox(height: 8),
                  Text('$_total klasifikasi', style: theme.textTheme.bodySmall),
                ],
              ),
            ),
            Expanded(child: _buildBody()),
          ],
        ),
      ),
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
          children: const <Widget>[
            SizedBox(height: 60),
            EmptyState(
              title: 'Klasifikasi tidak ditemukan',
              message: 'Coba kata kunci lain atau pilih sumber klasifikasi '
                  'yang berbeda.',
              icon: Icons.folder_off_outlined,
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
        separatorBuilder: (_, __) => const SizedBox(height: 8),
        itemBuilder: (context, index) {
          if (index >= _items.length) {
            return _loadingMore
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 16),
                    child: Center(child: CircularProgressIndicator()),
                  )
                : const SizedBox(height: 8);
          }

          return _ClassificationTile(row: _items[index]);
        },
      ),
    );
  }
}

class _ClassificationTile extends StatelessWidget {
  const _ClassificationTile({required this.row});

  final ClassificationRow row;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    final isTop = row.level == 1;
    final tint = isTop ? AppColors.rose600 : AppColors.zinc500;

    return Padding(
      padding: EdgeInsets.only(left: row.indent),
      child: AppCard(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
              decoration: BoxDecoration(
                color: tint.withOpacity(0.10),
                borderRadius: BorderRadius.circular(7),
              ),
              child: Text(
                row.code,
                style: theme.textTheme.labelSmall?.copyWith(
                  color: tint,
                  fontWeight: FontWeight.w800,
                ),
              ),
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    row.name,
                    style: isTop
                        ? theme.textTheme.titleSmall
                        : theme.textTheme.bodyMedium,
                  ),
                  const SizedBox(height: 2),
                  Text(row.levelLabel, style: theme.textTheme.bodySmall),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
