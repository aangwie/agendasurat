import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../core/widgets/status_badge.dart';
import '../../models/kode_wilayah.dart';

/// Kode Wilayah Kearsipan (Perbup Pacitan 87/2016) — baca saja.
class KodeWilayahScreen extends StatefulWidget {
  const KodeWilayahScreen({super.key});

  @override
  State<KodeWilayahScreen> createState() => _KodeWilayahScreenState();
}

class _KodeWilayahScreenState extends State<KodeWilayahScreen> {
  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();

  final List<KodeWilayahRow> _items = <KodeWilayahRow>[];

  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;
  int _total = 0;
  int _kecamatanCount = 0;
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
      final result = await AppScope.of(context).kodeWilayah.fetch(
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
        _total = result.meta.total;
        _kecamatanCount = result.kecamatanCount;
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

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Kode Wilayah'),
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
                    hint: 'Cari kode atau nama wilayah…',
                    onChanged: _onSearchChanged,
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          '$_kecamatanCount kecamatan · Perbup Pacitan 87/2016',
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
    );
  }

  Widget _buildBody() {
    if (_loading) {
      return const Center(child: CircularProgressIndicator());
    }

    if (_error != null && _items.isEmpty) {
      return ErrorView(message: _error!, onRetry: () => _load(reset: true));
    }

    if (_items.isEmpty) {
      return RefreshIndicator(
        onRefresh: () => _load(reset: true),
        child: ListView(
          physics: const AlwaysScrollableScrollPhysics(),
          children: const <Widget>[
            SizedBox(height: 60),
            EmptyState(
              title: 'Kode wilayah tidak ditemukan',
              message: 'Coba kata kunci lain seperti nama kecamatan atau kode.',
              icon: Icons.map_outlined,
            ),
          ],
        ),
      );
    }

    return RefreshIndicator(
      onRefresh: () => _load(reset: true),
      child: ListView.builder(
        controller: _scrollController,
        physics: const AlwaysScrollableScrollPhysics(),
        padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
        itemCount: _items.length + 1,
        itemBuilder: (context, index) {
          if (index >= _items.length) {
            return _loadingMore
                ? const Padding(
                    padding: EdgeInsets.symmetric(vertical: 16),
                    child: Center(child: CircularProgressIndicator()),
                  )
                : const SizedBox(height: 8);
          }

          return Padding(
            padding: const EdgeInsets.only(bottom: 8),
            child: _KodeTile(row: _items[index]),
          );
        },
      ),
    );
  }
}

class _KodeTile extends StatelessWidget {
  const _KodeTile({required this.row});

  final KodeWilayahRow row;

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    final color = switch (row.level) {
      1 => AppColors.rose600,
      2 => AppColors.navy900,
      3 => AppColors.amber600,
      4 => AppColors.violet600,
      _ => AppColors.zinc500,
    };

    return Padding(
      padding: EdgeInsets.only(left: row.indent),
      child: AppCard(
        padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
        borderColor: row.matched
            ? color.withOpacity(0.35)
            : theme.colorScheme.outlineVariant,
        child: Row(
          children: <Widget>[
            Icon(
              row.level <= 2
                  ? Icons.account_balance_outlined
                  : (row.level == 3
                      ? Icons.location_city_outlined
                      : Icons.place_outlined),
              size: 18,
              color: color,
            ),
            const SizedBox(width: 10),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Text(
                    row.code,
                    style: theme.textTheme.labelMedium?.copyWith(
                      fontWeight: FontWeight.w800,
                      letterSpacing: 0.2,
                    ),
                  ),
                  const SizedBox(height: 2),
                  Text(row.name, style: theme.textTheme.bodyMedium),
                ],
              ),
            ),
            const SizedBox(width: 8),
            StatusBadge(
              label: row.levelShortLabel,
              color: color,
              dense: true,
            ),
          ],
        ),
      ),
    );
  }
}
