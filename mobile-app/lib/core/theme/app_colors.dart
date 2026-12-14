import 'package:flutter/material.dart';

/// Palet warna yang mengikuti tema web Laravel (Tailwind):
/// rose-600 sebagai aksen utama, zinc untuk netral, navy & amber untuk
/// pembeda modul surat.
class AppColors {
  const AppColors._();

  static const Color rose50 = Color(0xFFFFF1F2);
  static const Color rose100 = Color(0xFFFFE4E6);
  static const Color rose200 = Color(0xFFFECDD3);
  static const Color rose400 = Color(0xFFFB7185);
  static const Color rose500 = Color(0xFFF43F5E);
  static const Color rose600 = Color(0xFFE11D48);
  static const Color rose700 = Color(0xFFBE123C);
  static const Color rose900 = Color(0xFF881337);

  static const Color zinc50 = Color(0xFFFAFAFA);
  static const Color zinc100 = Color(0xFFF4F4F5);
  static const Color zinc200 = Color(0xFFE4E4E7);
  static const Color zinc300 = Color(0xFFD4D4D8);
  static const Color zinc400 = Color(0xFFA1A1AA);
  static const Color zinc500 = Color(0xFF71717A);
  static const Color zinc600 = Color(0xFF52525B);
  static const Color zinc700 = Color(0xFF3F3F46);
  static const Color zinc800 = Color(0xFF27272A);
  static const Color zinc900 = Color(0xFF18181B);
  static const Color zinc950 = Color(0xFF09090B);

  static const Color navy700 = Color(0xFF1D4ED8);
  static const Color navy900 = Color(0xFF1E3A8A);
  static const Color amber50 = Color(0xFFFFFBEB);
  static const Color amber200 = Color(0xFFFDE68A);
  static const Color amber500 = Color(0xFFF59E0B);
  static const Color amber600 = Color(0xFFCA8A04);
  static const Color emerald500 = Color(0xFF10B981);
  static const Color emerald600 = Color(0xFF059669);
  static const Color sky600 = Color(0xFF0284C7);
  static const Color violet600 = Color(0xFF7C3AED);

  /// Warna aksen per jenis kartu statistik (mengikuti dashboard web).
  static Color accent(String name) {
    switch (name) {
      case 'rose':
        return rose600;
      case 'blue':
        return navy900;
      case 'amber':
        return amber600;
      case 'emerald':
        return emerald600;
      case 'violet':
        return violet600;
      case 'sky':
        return sky600;
      default:
        return zinc600;
    }
  }

  /// Gradien kop aplikasi (rose tua -> zinc gelap seperti panel login web).
  static const LinearGradient brandGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [Color(0xFF1F0712), zinc950, Color(0xFF0F172A)],
  );

  static const LinearGradient roseGradient = LinearGradient(
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
    colors: [rose500, rose700],
  );
}
