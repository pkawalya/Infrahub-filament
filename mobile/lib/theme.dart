import 'package:material_ui/material_ui.dart';

/// The look of the app; public/css/field.css is the same for the phone web.
abstract final class Look {
  static const bg = Color(0xFF667266);
  static const bgDeep = Color(0xFF58645A);
  static const card = Color(0xFF4D584F);
  static const inset = Color(0xFF434E46);
  static const nav = Color(0xFF5F6A5F);
  static const soft = Color(0xFFEEF2EC);
  static const lime = Color(0xFFD9E08F);
  static const ink = Color(0xFF1E241F);
  static const black = Color(0xFF171B18);
  static const orange = Color(0xFFFFB196);
  static const orangeBar = Color(0xFFF08A66);
  static const amber = Color(0xFFFFCF7D);
  static const green = Color(0xFF98EEB8);
  static const radius = BorderRadius.all(Radius.circular(6));

  static const small = TextStyle(color: soft, fontSize: 13);
  static const heading = TextStyle(fontSize: 21);

  static Color priority(String? value) => switch (value) {
    'high' || 'urgent' || 'critical' => orange,
    'low' => green,
    _ => amber,
  };

  static ThemeData theme() {
    const shape = RoundedRectangleBorder(borderRadius: radius);
    const text = TextStyle(fontFamily: 'Outfit', fontSize: 15, fontWeight: FontWeight.w500);
    OutlineInputBorder border(Color color) => OutlineInputBorder(
      borderRadius: radius,
      borderSide: BorderSide(color: color),
    );
    return ThemeData(
      brightness: Brightness.dark,
      fontFamily: 'Outfit',
      scaffoldBackgroundColor: Colors.transparent,
      colorScheme: const ColorScheme.dark(
        primary: lime, onPrimary: ink, secondary: lime, onSecondary: ink,
        surface: bgDeep, onSurface: Colors.white, error: orange, onError: ink,
      ),
      textTheme: const TextTheme(
        bodyMedium: TextStyle(fontSize: 15, height: 1.35),
        bodyLarge: TextStyle(fontSize: 16, height: 1.35),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
          backgroundColor: lime, foregroundColor: ink, disabledBackgroundColor: const Color(0x88D9E08F), disabledForegroundColor: ink,
          minimumSize: const Size.fromHeight(50), shape: shape, textStyle: text,
        ),
      ),
      outlinedButtonTheme: OutlinedButtonThemeData(
        style: OutlinedButton.styleFrom(
          foregroundColor: Colors.white, side: const BorderSide(color: lime),
          minimumSize: const Size.fromHeight(50), shape: shape, textStyle: text,
        ),
      ),
      textButtonTheme: TextButtonThemeData(
        style: TextButton.styleFrom(foregroundColor: Colors.white, minimumSize: const Size(48, 48), shape: shape, textStyle: text),
      ),
      inputDecorationTheme: InputDecorationTheme(
        filled: true, fillColor: inset, hintStyle: const TextStyle(color: Color(0xFFB9C2B8)),
        border: border(Colors.white24), enabledBorder: border(Colors.white24), focusedBorder: border(lime),
        errorBorder: border(orange), focusedErrorBorder: border(orange),
      ),
      snackBarTheme: const SnackBarThemeData(
        backgroundColor: black, behavior: SnackBarBehavior.floating, shape: shape,
        contentTextStyle: TextStyle(fontFamily: 'Outfit', color: Colors.white, fontSize: 15),
      ),
      bottomSheetTheme: const BottomSheetThemeData(
        backgroundColor: bgDeep,
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.vertical(top: Radius.circular(14))),
      ),
      dialogTheme: const DialogThemeData(backgroundColor: bgDeep, shape: shape),
    );
  }
}
