import 'package:flutter/material.dart';

import '../core/state/app_scope.dart';
import 'agenda/agenda_screen.dart';
import 'dashboard_screen.dart';
import 'jadwal/jadwal_screen.dart';
import 'letters/letters_hub_screen.dart';
import 'profile/profile_screen.dart';

/// Kerangka utama setelah login: lima tab dengan NavigationBar Material 3.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key});

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  static const int _agendaIndex = 2;

  int _index = 0;

  final GlobalKey<AgendaScreenState> _agendaKey =
      GlobalKey<AgendaScreenState>();

  late final List<Widget> _screens = <Widget>[
    const DashboardScreen(),
    const LettersHubScreen(),
    AgendaScreen(key: _agendaKey),
    const JadwalScreen(),
    const ProfileScreen(),
  ];

  void _select(int value) {
    setState(() => _index = value);

    // Membuka tab Agenda menandai notifikasi sudah dilihat (balon hilang)
    // sekaligus menyegarkan daftar agar permintaan/tanggapan terbaru tampil.
    if (value == _agendaIndex) {
      final services = AppScope.of(context);
      services.agendaNotifications.markSeen();
      _agendaKey.currentState?.refresh();
    }
  }

  @override
  Widget build(BuildContext context) {
    final count = AppScope.of(context).agendaNotifications.count;

    return Scaffold(
      body: IndexedStack(index: _index, children: _screens),
      bottomNavigationBar: NavigationBar(
        selectedIndex: _index,
        onDestinationSelected: _select,
        destinations: <NavigationDestination>[
          const NavigationDestination(
            icon: Icon(Icons.home_outlined),
            selectedIcon: Icon(Icons.home_rounded),
            label: 'Beranda',
          ),
          const NavigationDestination(
            icon: Icon(Icons.mail_outline_rounded),
            selectedIcon: Icon(Icons.mail_rounded),
            label: 'Surat',
          ),
          NavigationDestination(
            icon: ValueListenableBuilder<int>(
              valueListenable: count,
              builder: (context, value, child) => Badge(
                isLabelVisible: value > 0,
                label: Text(value > 99 ? '99+' : '$value'),
                child: child,
              ),
              child: const Icon(Icons.event_outlined),
            ),
            selectedIcon: ValueListenableBuilder<int>(
              valueListenable: count,
              builder: (context, value, child) => Badge(
                isLabelVisible: value > 0,
                label: Text(value > 99 ? '99+' : '$value'),
                child: child,
              ),
              child: const Icon(Icons.event_rounded),
            ),
            label: 'Agenda',
          ),
          const NavigationDestination(
            icon: Icon(Icons.event_note_outlined),
            selectedIcon: Icon(Icons.event_note_rounded),
            label: 'Jadwal',
          ),
          const NavigationDestination(
            icon: Icon(Icons.person_outline_rounded),
            selectedIcon: Icon(Icons.person_rounded),
            label: 'Profil',
          ),
        ],
      ),
    );
  }
}
