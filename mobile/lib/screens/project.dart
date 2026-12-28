import 'package:material_ui/material_ui.dart' hide Page;

import '../theme.dart';
import '../widgets.dart';
import 'attendance.dart';
import 'report.dart';
import 'tasks.dart';

class ProjectScreen extends StatefulWidget {
  const ProjectScreen(this.id, {super.key});
  final int id;
  @override
  State<ProjectScreen> createState() => _ProjectScreenState();
}

class _ProjectScreenState extends State<ProjectScreen> {
  final _loader = GlobalKey<LoaderState>();

  @override
  Widget build(BuildContext context) => Page(
    title: 'Project',
    onRefresh: () async => _loader.currentState?.reload(),
    child: Loader(key: _loader, load: (api) => api.get('/field/projects/${widget.id}'), builder: _body),
  );

  Widget _body(BuildContext context, dynamic p) {
    final left = p['days_left'] as int?, budget = p['budget'], tasks = p['tasks'], timeline = p['timeline'] as List;
    Widget pair(String a, String b, [TextStyle? style]) => Row(children: [Expanded(child: Text(a, style: style)), const SizedBox(width: 8), Expanded(child: Text(b, style: style, textAlign: TextAlign.end))]);

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        Expanded(
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Text(p['name'] as String, style: const TextStyle(fontSize: 22)),
            Text(joined([p['place'] ?? p['code'], if (p['manager'] != null) 'Manager: ${p['manager']}']), style: Look.small),
          ]),
        ),
        const SizedBox(width: 10),
        Tag(p['status_label'] as String, color: p['late'] ? Look.orange : null),
      ]),
      const SitePicture(),
      Panel(
        child: Column(children: [
          pair('Progress', '${p['progress']}%'),
          pair(left == null ? '' : left >= 0 ? '$left days left' : '${-left} days over', p['end_date'] == null ? '' : 'Ends ${day(p['end_date'] as String)}', Look.small),
          const SizedBox(height: 10),
          Bars(p['progress'] as num, bad: p['late'] as bool),
        ]),
      ),
      if (budget != null)
        Panel(
          child: Column(children: [
            pair('Budget used', '${budget['percent']}%'),
            pair('Spent ${budget['spent']}', 'of ${budget['total']}', Look.small),
            const SizedBox(height: 10),
            Bars((budget['percent'] as num).clamp(0, 100), bad: budget['percent'] > 100, label: '${budget['percent']}% of the budget used'),
          ]),
        ),
      if (tasks != null)
        Panel(
          onTap: () => open(context, TasksScreen(project: widget.id)),
          child: Row(children: [
            Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [const Text('Tasks'), Text('${tasks['done']} of ${tasks['total']} done', style: Look.small)])),
            Text(tasks['overdue'] > 0 ? '${tasks['overdue']} overdue' : 'None overdue', style: TextStyle(color: tasks['overdue'] > 0 ? Look.orange : Look.soft)),
            const Icon(Icons.chevron_right, size: 20),
          ]),
        ),
      Row(children: [
        Expanded(child: FilledButton(onPressed: () => open(context, ReportScreen(project: widget.id)), child: const Text('Send site report', textAlign: TextAlign.center))),
        const SizedBox(width: 12),
        Expanded(child: OutlinedButton(onPressed: () => open(context, AttendanceScreen(project: widget.id)), child: const Text('Attendance'))),
      ]),
      if (timeline.isNotEmpty) ...[
        const Padding(padding: EdgeInsets.only(top: 24, bottom: 10), child: Text('Project timeline', style: Look.heading)),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal, clipBehavior: Clip.none,
          child: Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            for (final (i, m) in timeline.indexed)
              Padding(
                // Steps up as in the design, then stays level.
                padding: EdgeInsets.only(bottom: 14.0 * i.clamp(0, 4)),
                child: SizedBox(
                  width: 128,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                    Padding(padding: const EdgeInsets.only(right: 8), child: Text(m['name'] as String, maxLines: 2, overflow: TextOverflow.ellipsis)),
                    Container(height: 5, margin: const EdgeInsets.symmetric(vertical: 7), color: m['status'] == 'completed' ? Look.lime : m['late'] ? Look.orangeBar : Colors.white60),
                    Text(day(m['date'] as String), style: Look.small),
                  ]),
                ),
              ),
          ]),
        ),
      ],
    ]);
  }
}
