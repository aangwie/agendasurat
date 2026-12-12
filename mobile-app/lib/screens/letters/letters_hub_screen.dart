import 'package:flutter/material.dart';

import '../../core/state/app_scope.dart';
import '../../core/theme/app_colors.dart';
import '../../core/widgets/app_card.dart';
import '../../models/numbered_letter.dart';
import '../classification/classification_screen.dart';
import '../kode_wilayah/kode_wilayah_screen.dart';
import 'incoming_letters_screen.dart';
import 'numbered_letters_screen.dart';

/// Pusat modul surat: surat masuk, keluar, tugas, SK Kadis, klasifikasi.
class LettersHubScreen extends StatelessWidget {
  const LettersHubScreen({super.key});

  @override
  Widget build(BuildContext context) {
    // SK Kadis hanya untuk administrator (sama seperti menu web).
    final isAdmin = AppScope.of(context).session.user?.isAdmin ?? false;

    final modules = <_ModuleEntry>[
      const _ModuleEntry(
        title: 'Surat Masuk',
        description: 'Pencatatan & disposisi',
        icon: Icons.move_to_inbox_rounded,
        accent: AppColors.rose600,
      ),
      const _ModuleEntry(
        title: 'Surat Keluar',
        description: 'Arsip nomor surat keluar',
        icon: Icons.send_rounded,
        accent: AppColors.navy900,
      ),
      const _ModuleEntry(
        title: 'Surat Tugas',
        description: 'Penugasan pegawai dinas',
        icon: Icons.assignment_outlined,
        accent: AppColors.amber600,
      ),
      const _ModuleEntry(
        title: 'SK Kadis',
        description: 'Keputusan kepala dinas',
        icon: Icons.gavel_rounded,
        accent: AppColors.violet600,
        adminOnly: true,
      ),
      const _ModuleEntry(
        title: 'Klasifikasi',
        description: 'Kode arsip Permendagri',
        icon: Icons.folder_copy_outlined,
        accent: AppColors.sky600,
      ),
      const _ModuleEntry(
        title: 'Kode Wilayah',
        description: 'Kode wilayah kearsipan',
        icon: Icons.map_outlined,
        accent: AppColors.emerald600,
      ),
    ];

    final visibleModules = <_ModuleEntry>[
      for (final module in modules)
        if (!module.adminOnly || isAdmin) module,
    ];

    return Scaffold(
      appBar: AppBar(title: const Text('Manajemen Surat')),
      body: SafeArea(
        child: GridView.builder(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
          gridDelegate: const SliverGridDelegateWithFixedCrossAxisCount(
            crossAxisCount: 2,
            mainAxisExtent: 138,
            crossAxisSpacing: 12,
            mainAxisSpacing: 12,
          ),
          itemCount: visibleModules.length,
          itemBuilder: (context, index) {
            final module = visibleModules[index];

            return AppCard(
              padding: const EdgeInsets.all(14),
              onTap: () => _openModule(context, module.title),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: <Widget>[
                  Container(
                    width: 40,
                    height: 40,
                    decoration: BoxDecoration(
                      color: module.accent.withOpacity(0.10),
                      borderRadius: BorderRadius.circular(12),
                    ),
                    child: Icon(
                      module.icon,
                      color: module.accent,
                      size: 20,
                    ),
                  ),
                  const Spacer(),
                  Text(
                    module.title,
                    maxLines: 1,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.titleSmall,
                  ),
                  const SizedBox(height: 2),
                  Text(
                    module.description,
                    maxLines: 2,
                    overflow: TextOverflow.ellipsis,
                    style: Theme.of(context).textTheme.bodySmall,
                  ),
                ],
              ),
            );
          },
        ),
      ),
    );
  }

  void _openModule(BuildContext context, String title) {
    final Widget screen = switch (title) {
      'Surat Masuk' => const IncomingLettersScreen(),
      'Surat Keluar' =>
        const NumberedLettersScreen(module: LetterModule.outgoing),
      'Surat Tugas' => const NumberedLettersScreen(module: LetterModule.task),
      'SK Kadis' => const NumberedLettersScreen(module: LetterModule.skKadis),
      'Kode Wilayah' => const KodeWilayahScreen(),
      _ => const ClassificationScreen(),
    };

    Navigator.of(context).push(
      MaterialPageRoute<void>(builder: (_) => screen),
    );
  }
}

class _ModuleEntry {
  const _ModuleEntry({
    required this.title,
    required this.description,
    required this.icon,
    required this.accent,
    this.adminOnly = false,
  });

  final String title;
  final String description;
  final IconData icon;
  final Color accent;

  /// Menu yang hanya ditampilkan untuk administrator.
  final bool adminOnly;
}
