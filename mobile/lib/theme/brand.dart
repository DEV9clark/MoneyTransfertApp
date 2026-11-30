import 'package:flutter/material.dart';

/// Charte NISI'S Transfert (couleurs relevées sur le logo).
class Brand {
  static const Color navy = Color(0xFF074A90); // bleu du logo
  static const Color navyDark = Color(0xFF04254A);
  static const Color orange = Color(0xFFEB740C); // orange « Transfert »
  static const Color orangeDark = Color(0xFFC85F07);
  static const Color background = Color(0xFFF5F7FB);

  static const String logo = 'assets/images/logo.png';

  /// Dégradé du symbole du logo (orange vers bleu).
  static const LinearGradient gradient = LinearGradient(
    colors: [orange, navy],
    begin: Alignment.topLeft,
    end: Alignment.bottomRight,
  );

  static ThemeData theme() {
    final scheme = ColorScheme.fromSeed(
      seedColor: navy,
      primary: navy,
      onPrimary: Colors.white,
      secondary: orange,
      onSecondary: Colors.white,
      surface: Colors.white,
    ).copyWith(
      primaryContainer: const Color(0xFFDCE8F6),
      onPrimaryContainer: navyDark,
      secondaryContainer: const Color(0xFFFFE6D1),
      onSecondaryContainer: const Color(0xFF6B3304),
    );

    final rounded = RoundedRectangleBorder(borderRadius: BorderRadius.circular(14));

    return ThemeData(
      useMaterial3: true,
      colorScheme: scheme,
      scaffoldBackgroundColor: background,
      appBarTheme: const AppBarTheme(
        backgroundColor: Colors.white,
        foregroundColor: navy,
        elevation: 0,
        scrolledUnderElevation: 1,
        centerTitle: false,
        titleTextStyle: TextStyle(color: navy, fontSize: 20, fontWeight: FontWeight.w700),
      ),
      // Boutons principaux : orange NISI'S
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: orange,
          foregroundColor: Colors.white,
          disabledBackgroundColor: orange.withAlpha(110),
          disabledForegroundColor: Colors.white,
          shape: rounded,
          textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700, letterSpacing: .2),
        ),
      ),
      // Boutons secondaires : contour bleu
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: navy,
          side: const BorderSide(color: navy, width: 1.4),
          shape: rounded,
          minimumSize: const Size.fromHeight(48),
          textStyle: const TextStyle(fontWeight: FontWeight.w600),
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(foregroundColor: navy, textStyle: const TextStyle(fontWeight: FontWeight.w600)),
      ),
      floatingActionButtonTheme: const FloatingActionButtonThemeData(
        backgroundColor: orange,
        foregroundColor: Colors.white,
        extendedTextStyle: TextStyle(fontWeight: FontWeight.w700, fontSize: 16),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(14)),
        enabledBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: Color(0xFFD5DCE6)),
        ),
        focusedBorder: OutlineInputBorder(
          borderRadius: BorderRadius.circular(14),
          borderSide: const BorderSide(color: navy, width: 1.8),
        ),
      ),
      cardTheme: CardThemeData(
        color: Colors.white,
        elevation: 0,
        margin: const EdgeInsets.symmetric(vertical: 6),
        shape: RoundedRectangleBorder(
          borderRadius: BorderRadius.circular(16),
          side: const BorderSide(color: Color(0xFFE6EBF2)),
        ),
      ),
      chipTheme: ChipThemeData(
        backgroundColor: const Color(0xFFDCE8F6),
        labelStyle: const TextStyle(color: navyDark, fontWeight: FontWeight.w600),
        side: BorderSide.none,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(20)),
      ),
      progressIndicatorTheme: const ProgressIndicatorThemeData(color: orange),
      snackBarTheme: const SnackBarThemeData(backgroundColor: navyDark, behavior: SnackBarBehavior.floating),
    );
  }
}

/// Logo NISI'S (rond) à la taille voulue.
class BrandLogo extends StatelessWidget {
  final double size;

  const BrandLogo({super.key, this.size = 120});

  @override
  Widget build(BuildContext context) {
    return Image.asset(
      Brand.logo,
      width: size,
      height: size,
      filterQuality: FilterQuality.medium,
      semanticLabel: "NISI'S Transfert",
    );
  }
}
