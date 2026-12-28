import 'package:material_ui/material_ui.dart' hide Page;

import '../theme.dart';
import '../widgets.dart';
import 'attendance.dart';
import 'materials.dart';
import 'me.dart';
import 'project.dart';
import 'reports.dart';
import 'safety.dart';
import 'tasks.dart';

class HomeScreen extends StatefulWidget {
  const HomeScreen({super.key});
  @override
  State<HomeScreen> createState() => _HomeScreenState();
}

class _HomeScreenState extends State<HomeScreen> {
  final _loader = GlobalKey<LoaderState>();

  Future<void> _show(Widget screen) async {
    await open(context, screen);
    await _loader.currentState?.reload();
  }

  @override
  Widget build(BuildContext context) => SafeArea(
    child: RefreshIndicator(
      color: Look.ink, backgroundColor: Look.lime,
      onRefresh: () async => _loader.currentState?.reload(),
      child: ListView(padding: const EdgeInsets.fromLTRB(16, 10, 16, 24), children: [
        Center(
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 600),
            child: Column(children: [
              Loader(key: _loader, load: (api) => api.get('/field/home'), builder: _body),
            ]),
          ),
        ),
      ]),
    ),
  );

  Widget _body(BuildContext context, dynamic d) {
    final hour = DateTime.now().hour, can = d['can'], projects = d['projects'] as List;
    final active = projects.where((p) => p['status'] == 'active').toList();
    final shown = (active.isEmpty ? projects : active).take(3).toList();
    final tiles = [
      if (can['tasks']) ('My tasks', '${d['my_open_tasks']}', 'still open', const TasksScreen(mine: true)),
      if (d['attendance'] != null) ('On site today', '${d['attendance']['present']}', 'checked in', const AttendanceScreen()),
      if (can['materials']) ('Materials', null, 'stock and requests', const MaterialsScreen()),
      if (can['safety']) ('Safety', null, 'report a hazard', const SafetyScreen()),
      if (can['reports']) ('Site reports', null, 'sent so far', const ReportsScreen()),
    ];

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Avatar(d['user']['name'] as String, color: Look.card),
        const SizedBox(width: 12),
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text('${hour < 12 ? 'Good morning' : hour < 18 ? 'Good afternoon' : 'Good evening'}, ${(d['user']['name'] as String).split(' ').first}', style: Look.small),
            Text(d['user']['company'] as String? ?? 'InfraHub', style: const TextStyle(fontSize: 18), maxLines: 1, overflow: TextOverflow.ellipsis),
          ]),
        ),
        Square(icon: Icons.notifications_none, label: 'Notifications', dot: d['unread'] > 0, onTap: () => _show(const NotificationsScreen())),
      ]),
      const SizedBox(height: 14),
      const Outbox(),
      Row(children: [
        const Expanded(child: Text('Active projects', style: Look.heading)),
        if (projects.length > shown.length) TextButton(onPressed: () => _show(const ProjectsScreen()), child: const Text('See more', style: Look.small)),
      ]),
      if (shown.isEmpty) const Empty('You are not on a project yet. Your administrator can add you to one.') else const SitePicture(),
      for (final p in shown) ProjectCard(p, onTap: () => _show(ProjectScreen(p['id'] as int))),
      for (final a in d['alerts'] as List)
        Panel(
          onTap: () => _show(switch (a['kind']) {
            'safety' => const SafetyScreen(),
            'materials' => const MaterialsScreen(),
            _ => const TasksScreen(mine: true, status: 'overdue'),
          }),
          child: Row(children: [Expanded(child: Text(a['text'] as String, style: const TextStyle(color: Look.orange))), const Icon(Icons.chevron_right, size: 20)]),
        ),
      LayoutBuilder(
        builder: (context, box) => Wrap(spacing: 12, runSpacing: 12, children: [
          for (final (title, number, text, screen) in tiles)
            SizedBox(
              width: (box.maxWidth - 12) / 2,
              child: Panel(
                gap: 0, onTap: () => _show(screen),
                child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  Text(title),
                  SizedBox(height: 34, child: number == null ? const Align(alignment: Alignment.centerLeft, child: Icon(Icons.arrow_forward, size: 20, color: Look.lime)) : Text(number, textScaler: TextScaler.noScaling, style: const TextStyle(fontSize: 25))),
                  Text(text, style: Look.small),
                ]),
              ),
            ),
        ]),
      ),
    ]);
  }
}

class ProjectCard extends StatelessWidget {
  const ProjectCard(this.p, {super.key, required this.onTap});
  final dynamic p;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) => Panel(
    onTap: onTap,
    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(p['name'] as String, style: const TextStyle(fontSize: 18)),
            Text('${p['place'] ?? p['code'] ?? ''}', style: Look.small),
          ]),
        ),
        const SizedBox(width: 10),
        Tag(p['status_label'] as String, color: p['late'] ? Look.orange : null),
      ]),
      const SizedBox(height: 12),
      Row(children: [const Expanded(child: Text('Progress', style: Look.small)), Text('${p['progress']}%', style: Look.small)]),
      const SizedBox(height: 6),
      Bars(p['progress'] as num, bad: p['late'] as bool),
    ]),
  );
}

class ProjectsScreen extends StatefulWidget {
  const ProjectsScreen({super.key});
  @override
  State<ProjectsScreen> createState() => _ProjectsScreenState();
}

class _ProjectsScreenState extends State<ProjectsScreen> {
  String _search = '';
  @override
  Widget build(BuildContext context) => Page(
    title: 'Projects',
    child: Column(children: [
      TextField(decoration: const InputDecoration(hintText: 'Search by name or code', prefixIcon: Icon(Icons.search)), onChanged: (v) => setState(() => _search = v.toLowerCase())),
      const SizedBox(height: 14),
      Loader(
        load: (api) => api.get('/field/home'),
        builder: (context, d) {
          final found = (d['projects'] as List).where((p) => '${p['name']} ${p['code']}'.toLowerCase().contains(_search)).toList();
          return Column(children: [
            if (found.isEmpty) const Empty('No projects found.'),
            for (final p in found) ProjectCard(p, onTap: () => open(context, ProjectScreen(p['id'] as int))),
          ]);
        },
      ),
    ]),
  );
}
