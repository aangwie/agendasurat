import 'package:flutter/material.dart';

import 'app_colors.dart';

/// Tema Material 3 dengan aksen rose-600 seperti versi web.
class AppTheme {
  const AppTheme._();

  static ThemeData light() => _build(Brightness.light);

  static ThemeData dark() => _build(Brightness.dark);

  static ThemeData _build(Brightness brightness) {
    final isDark = brightness == Brightness.dark;

    final scheme = ColorScheme.fromSeed(
      seedColor: AppColors.rose600,
      brightness: brightness,
    ).copyWith(
      primary: isDark ? AppColors.rose400 : AppColors.rose600,
      onPrimary: isDark ? AppColors.zinc950 : Colors.white,
      primaryContainer: isDark ? AppColors.rose900 : AppColors.rose50,
      onPrimaryContainer: isDark ? AppColors.rose100 : AppColors.rose700,
      secondary: isDark ? const Color(0xFF93C5FD) : AppColors.navy900,
      onSecondary: isDark ? AppColors.zinc950 : Colors.white,
      tertiary: isDark ? const Color(0xFFFCD34D) : AppColors.amber600,
      surface: isDark ? AppColors.zinc900 : Colors.white,
      onSurface: isDark ? AppColors.zinc50 : AppColors.zinc900,
      surfaceContainerLowest: isDark ? AppColors.zinc950 : Colors.white,
      surfaceContainerLow: isDark ? AppColors.zinc900 : AppColors.zinc50,
      surfaceContainer: isDark ? const Color(0xFF1F1F23) : AppColors.zinc100,
      surfaceContainerHigh: isDark ? AppColors.zinc700 : AppColors.zinc200,
      outline: isDark ? AppColors.zinc700 : AppColors.zinc400,
      outlineVariant: isDark ? AppColors.zinc700 : AppColors.zinc200,
      error: isDark ? AppColors.rose400 : AppColors.rose600,
      onError: isDark ? AppColors.zinc950 : Colors.white,
    );

    final textTheme = _textTheme(isDark);
    final fieldBorderColor = isDark ? AppColors.zinc700 : AppColors.zinc200;

    return ThemeData(
      useMaterial3: true,
      brightness: brightness,
      colorScheme: scheme,
      scaffoldBackgroundColor: isDark ? AppColors.zinc950 : AppColors.zinc100,
      textTheme: textTheme,
      splashFactory: InkSparkle.splashFactory,
      appBarTheme: AppBarTheme(
        backgroundColor: isDark ? AppColors.zinc950 : AppColors.zinc100,
        foregroundColor: isDark ? AppColors.zinc50 : AppColors.zinc900,
        surfaceTintColor: Colors.transparent,
        elevation: 0,
        scrolledUnderElevation: 0,
        centerTitle: false,
        titleTextStyle: textTheme.titleLarge,
      ),
      navigationBarTheme: NavigationBarThemeData(
        backgroundColor: isDark ? AppColors.zinc900 : Colors.white,
        surfaceTintColor: Colors.transparent,
        indicatorColor: scheme.primary.withOpacity(0.14),
        elevation: 0,
        height: 70,
        labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
        labelTextStyle: WidgetStateProperty.resolveWith((states) {
          final selected = states.contains(WidgetState.selected);
          return TextStyle(
            fontSize: 11.5,
            fontWeight: selected ? FontWeight.w700 : FontWeight.w500,
            color: selected ? scheme.primary : scheme.onSurfaceVariant,
          );
        }),
        iconTheme: WidgetStateProperty.resolveWith((states) {
          final selected = states.contains(WidgetState.selected);
          return IconThemeData(
            size: 24,
            color: selected ? scheme.primary : scheme.onSurfaceVariant,
          );
        }),
      ),
      inputDecorationTheme: _inputTheme(isDark, scheme, fieldBorderColor),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          minimumSize: const Size.fromHeight(52),
          backgroundColor: scheme.primary,
          foregroundColor: scheme.onPrimary,
          textStyle: const TextStyle(fontSize: 15, fontWeight: FontWeight.w700),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          minimumSize: const Size.fromHeight(48),
          foregroundColor: isDark ? AppColors.zinc100 : AppColors.zinc800,
          side: BorderSide(color: fieldBorderColor),
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w600),
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(
          foregroundColor: scheme.primary,
          textStyle: const TextStyle(fontSize: 14, fontWeight: FontWeight.w700),
        ),
      ),
      chipTheme: _chipTheme(isDark, scheme, fieldBorderColor),
      snackBarTheme: SnackBarThemeData(
        behavior: SnackBarBehavior.floating,
        backgroundColor: isDark ? AppColors.zinc100 : AppColors.zinc900,
        contentTextStyle: TextStyle(
          color: isDark ? AppColors.zinc900 : Colors.white,
          fontSize: 13.5,
        ),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12)),
      ),
      dividerTheme: DividerThemeData(
        color: isDark ? AppColors.zinc800 : AppColors.zinc200,
        thickness: 1,
        space: 1,
      ),
      progressIndicatorTheme: ProgressIndicatorThemeData(color: scheme.primary),
      listTileTheme: ListTileThemeData(
        iconColor: isDark ? AppColors.zinc400 : AppColors.zinc500,
        contentPadding: const EdgeInsets.symmetric(horizontal: 4),
      ),
      bottomSheetTheme: BottomSheetThemeData(
        backgroundColor: isDark ? AppColors.zinc900 : Colors.white,
        surfaceTintColor: Colors.transparent,
        shape: const RoundedRectangleBorder(
          borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
        ),
      ),
    );
  }

  static InputDecorationTheme _inputTheme(
    bool isDark,
    ColorScheme scheme,
    Color borderColor,
  ) {
    return InputDecorationTheme(
      filled: true,
      fillColor: isDark ? AppColors.zinc900 : Colors.white,
      contentPadding: const EdgeInsets.symmetric(horizontal: 16, vertical: 15),
      hintStyle: TextStyle(
        color: isDark ? AppColors.zinc500 : AppColors.zinc400,
        fontSize: 14,
      ),
      labelStyle: TextStyle(
        color: isDark ? AppColors.zinc400 : AppColors.zinc500,
        fontSize: 14,
        fontWeight: FontWeight.w600,
      ),
      border: _fieldBorder(borderColor),
      enabledBorder: _fieldBorder(borderColor),
      focusedBorder: _fieldBorder(scheme.primary, width: 1.6),
      errorBorder: _fieldBorder(scheme.error),
      focusedErrorBorder: _fieldBorder(scheme.error, width: 1.6),
      errorMaxLines: 3,
      errorStyle: TextStyle(fontSize: 12, color: scheme.error),
    );
  }

  static ChipThemeData _chipTheme(
    bool isDark,
    ColorScheme scheme,
    Color borderColor,
  ) {
    return ChipThemeData(
      backgroundColor: isDark ? AppColors.zinc800 : AppColors.zinc100,
      selectedColor: scheme.primary.withOpacity(0.14),
      side: BorderSide(color: borderColor),
      labelStyle: TextStyle(
        fontSize: 12.5,
        fontWeight: FontWeight.w600,
        color: isDark ? AppColors.zinc200 : AppColors.zinc700,
      ),
      secondaryLabelStyle: TextStyle(
        fontSize: 12.5,
        fontWeight: FontWeight.w700,
        color: scheme.primary,
      ),
      shape: const StadiumBorder(),
      showCheckmark: false,
      padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 8),
    );
  }

  static OutlineInputBorder _fieldBorder(Color color, {double width = 1}) {
    return OutlineInputBorder(
      borderRadius: BorderRadius.circular(14),
      borderSide: BorderSide(color: color, width: width),
    );
  }

  static TextTheme _textTheme(bool isDark) {
    final color = isDark ? AppColors.zinc50 : AppColors.zinc900;
    final muted = isDark ? AppColors.zinc400 : AppColors.zinc500;

    return TextTheme(
      displaySmall: TextStyle(
        fontSize: 30,
        fontWeight: FontWeight.w800,
        letterSpacing: -0.6,
        color: color,
      ),
      headlineMedium: TextStyle(
        fontSize: 24,
        fontWeight: FontWeight.w800,
        letterSpacing: -0.4,
        color: color,
      ),
      headlineSmall: TextStyle(
        fontSize: 20,
        fontWeight: FontWeight.w800,
        letterSpacing: -0.2,
        color: color,
      ),
      titleLarge: TextStyle(
        fontSize: 19,
        fontWeight: FontWeight.w800,
        letterSpacing: -0.2,
        color: color,
      ),
      titleMedium: TextStyle(
        fontSize: 15.5,
        fontWeight: FontWeight.w700,
        color: color,
      ),
      titleSmall: TextStyle(
        fontSize: 13.5,
        fontWeight: FontWeight.w700,
        color: color,
      ),
      bodyLarge: TextStyle(fontSize: 15, height: 1.45, color: color),
      bodyMedium: TextStyle(fontSize: 14, height: 1.45, color: color),
      bodySmall: TextStyle(fontSize: 12.5, height: 1.4, color: muted),
      labelLarge: TextStyle(
        fontSize: 14,
        fontWeight: FontWeight.w700,
        color: color,
      ),
      labelMedium: TextStyle(
        fontSize: 12,
        fontWeight: FontWeight.w600,
        color: muted,
      ),
      labelSmall: TextStyle(
        fontSize: 10.5,
        fontWeight: FontWeight.w700,
        letterSpacing: 0.6,
        color: muted,
      ),
    );
  }
}
