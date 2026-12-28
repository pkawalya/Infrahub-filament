import 'package:material_ui/material_ui.dart' hide Page;

import '../theme.dart';
import 'attendance.dart';
import 'home.dart';
import 'me.dart';
import 'report.dart';
import 'tasks.dart';

/// The five main screens and the bar at the bottom.
class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int _at = 0;
  final _seen = {0}; // a screen loads when it is first opened

  static const _tabs = [
    (Icons.home_outlined, 'Home', HomeScreen()),
    (Icons.assignment_outlined, 'Tasks', TasksScreen()),
    (Icons.photo_camera_outlined, 'Report', ReportScreen()),
    (Icons.groups_outlined, 'Team', AttendanceScreen()),
    (Icons.person_outline, 'Me', MeScreen()),
  ];

  void _go(int i) => setState(() { _at = i; _seen.add(i); });

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: _at == 0,
    onPopInvokedWithResult: (done, _) { if (!done) _go(0); },
    child: Scaffold(
      body: IndexedStack(index: _at, children: [for (final (i, tab) in _tabs.indexed) _seen.contains(i) ? tab.$3 : const SizedBox()]),
      bottomNavigationBar: ColoredBox(
        color: Look.nav,
        child: SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 7),
            child: Row(children: [
              for (final (i, tab) in _tabs.indexed)
                Expanded(
                  child: Semantics(
                    button: true, selected: i == _at,
                    child: Material(
                      color: i == _at ? Look.inset : Colors.transparent, borderRadius: Look.radius,
                      child: InkWell(
                        borderRadius: Look.radius, onTap: () => _go(i),
                        child: Padding(
                          padding: const EdgeInsets.symmetric(vertical: 7),
                          child: Column(mainAxisSize: MainAxisSize.min, children: [
                            Icon(tab.$1, size: 24),
                            const SizedBox(height: 3),
                            Text(tab.$2, style: const TextStyle(fontSize: 12), maxLines: 1, textScaler: MediaQuery.textScalerOf(context).clamp(maxScaleFactor: 1.3)),
                          ]),
                        ),
                      ),
                    ),
                  ),
                ),
            ]),
          ),
        ),
      ),
    ),
  );
}
