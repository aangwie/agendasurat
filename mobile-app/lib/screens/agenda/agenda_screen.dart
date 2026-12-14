import 'dart:async';

import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/widgets/empty_state.dart';
import '../../core/widgets/info_row.dart';
import '../../models/agenda.dart';
import 'agenda_form_screen.dart';
import 'widgets/agenda_tile.dart';

/// Daftar agenda kegiatan dan peminjaman ruangan/kendaraan.
class AgendaScreen extends StatefulWidget {
  const AgendaScreen({super.key});

  @override
  State<AgendaScreen> createState() => AgendaScreenState();
}

class AgendaScreenState extends State<AgendaScreen> {
  final TextEditingController _searchController = TextEditingController();
  final ScrollController _scrollController = ScrollController();

  final List<Agenda> _items = <Agenda>[];

  bool _loading = true;
  bool _loadingMore = false;
  String? _error;
  int _page = 1;
  bool _hasMore = false;
  int _total = 0;
  int _upcoming = 0;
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

  /// Muat ulang daftar agenda (dipakai saat tab Agenda dibuka kembali).
  Future<void> refresh() => _load(reset: true);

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
      final result = await AppScope.of(context).agenda.fetch(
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
        _upcoming = result.upcoming;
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

  Future<void> _openForm({Agenda? agenda}) async {
    await Navigator.of(context).push<bool>(
      MaterialPageRoute<bool>(
        builder: (_) => AgendaFormScreen(agenda: agenda),
      ),
    );

    await _load(reset: true);
  }

  Future<void> _confirmDelete(Agenda agenda) async {
    if (!(AppScope.of(context).session.user?.isAdmin ?? false)) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(
          content: Text('Hanya administrator yang dapat menghapus agenda.'),
        ),
      );
      return;
    }

    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Hapus agenda?'),
        content: Text(
          'Agenda "${agenda.participants}" pada ${agenda.dateLabel} '
          'akan dihapus.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Hapus'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context).agenda.delete(agenda.id);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(reset: true);
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _approve(Agenda agenda) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Setujui permintaan?'),
        content: Text(
          'Permintaan peminjaman ${agenda.tempatLabel} pada '
          '${agenda.dateLabel} akan disetujui.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Setujui'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context).agenda.approve(agenda.id);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(reset: true);
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _reject(Agenda agenda) async {
    final controller = TextEditingController();
    final note = await showDialog<String>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Tolak permintaan?'),
        content: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: <Widget>[
            Text(
              'Permintaan peminjaman ${agenda.tempatLabel} pada '
              '${agenda.dateLabel} akan ditolak.',
            ),
            const SizedBox(height: 12),
            TextField(
              controller: controller,
              maxLength: 255,
              maxLines: 3,
              textCapitalization: TextCapitalization.sentences,
              decoration: const InputDecoration(
                labelText: 'Alasan penolakan (opsional)',
                border: OutlineInputBorder(),
              ),
            ),
          ],
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(),
            child: const Text('Batal'),
          ),
          FilledButton(
            style: FilledButton.styleFrom(
              backgroundColor: Theme.of(dialogContext).colorScheme.error,
            ),
            onPressed: () =>
                Navigator.of(dialogContext).pop(controller.text.trim()),
            child: const Text('Tolak'),
          ),
        ],
      ),
    );

    controller.dispose();

    if (note == null || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context)
          .agenda
          .reject(agenda.id, note: note.isEmpty ? null : note);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(reset: true);
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _markReturned(Agenda agenda) async {
    final picked = await showDatePicker(
      context: context,
      initialDate: DateTime.now(),
      firstDate: DateTime(2000),
      lastDate: DateTime(2100),
      helpText: 'Tanggal kendaraan kembali',
    );

    if (picked == null || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context)
          .agenda
          .markReturned(agenda.id, tanggalKembali: picked);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(reset: true);
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  Future<void> _cancelReturn(Agenda agenda) async {
    final confirmed = await showDialog<bool>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: const Text('Batalkan konfirmasi kembali?'),
        content: Text(
          'Kendaraan ${agenda.tempatLabel} akan kembali berstatus Dipinjam '
          'dan tanggal kembali dihapus.',
        ),
        actions: <Widget>[
          TextButton(
            onPressed: () => Navigator.of(dialogContext).pop(false),
            child: const Text('Batal'),
          ),
          FilledButton(
            onPressed: () => Navigator.of(dialogContext).pop(true),
            child: const Text('Ya, batalkan'),
          ),
        ],
      ),
    );

    if (confirmed != true || !mounted) {
      return;
    }

    final messenger = ScaffoldMessenger.of(context);

    try {
      final message = await AppScope.of(context).agenda.cancelReturn(agenda.id);
      messenger.showSnackBar(SnackBar(content: Text(message)));
      await _load(reset: true);
    } catch (error) {
      messenger.showSnackBar(SnackBar(content: Text(error.toString())));
    }
  }

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Agenda'),
        actions: <Widget>[
          IconButton(
            tooltip: 'Segarkan',
            onPressed: () => _load(reset: true),
            icon: const Icon(Icons.refresh_rounded),
          ),
        ],
      ),
      floatingActionButton: FloatingActionButton.extended(
        onPressed: () => _openForm(),
        icon: const Icon(Icons.add_rounded),
        label: const Text('Agenda'),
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
                    hint: 'Cari tempat, kegiatan, penanggung jawab…',
                    onChanged: _onSearchChanged,
                  ),
                  const SizedBox(height: 8),
                  Row(
                    children: <Widget>[
                      Expanded(
                        child: Text(
                          '$_upcoming agenda mendatang',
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
              title: 'Belum ada agenda',
              message: 'Catat peminjaman ruangan atau kendaraan melalui '
                  'tombol Agenda.',
              icon: Icons.event_available_outlined,
            ),
          ],
        ),
      );
    }

    final isAdmin =
        AppScope.of(context).session.user?.isAdmin ?? false;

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

          final agenda = _items[index];
          return AgendaTile(
            agenda: agenda,
            onTap: agenda.canEdit ? () => _openForm(agenda: agenda) : null,
            onApprove: agenda.canApprove ? () => _approve(agenda) : null,
            onReject: agenda.canApprove ? () => _reject(agenda) : null,
            onReturn:
                agenda.canMarkReturned ? () => _markReturned(agenda) : null,
            onCancelReturn:
                agenda.canCancelReturn ? () => _cancelReturn(agenda) : null,
            onDelete:
                isAdmin && agenda.canDelete ? () => _confirmDelete(agenda) : null,
          );
        },
      ),
    );
  }
}
