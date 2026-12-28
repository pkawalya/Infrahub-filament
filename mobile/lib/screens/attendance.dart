import 'package:material_ui/material_ui.dart' hide Page;

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class AttendanceScreen extends StatefulWidget {
  const AttendanceScreen({super.key, this.project});
  final int? project;
  @override
  State<AttendanceScreen> createState() => _AttendanceScreenState();
}

class _AttendanceScreenState extends State<AttendanceScreen> {
  int? _project;
  String _role = '';
  final _busy = <int>{};
  final _loader = GlobalKey<LoaderState>();

  Future<Loaded> _load(Api api) async {
    final home = await api.get('/field/home');
    final projects = ProjectPicker.openOnes(home.data);
    _project ??= ProjectPicker.first(api, projects, widget.project);
    final open = home.data['can']['attendance'] as bool;
    final today = open && _project != null ? await api.get('/field/attendance', {'project_id': '$_project', 'date': iso(DateTime.now())}) : null;
    return Loaded({'data': {'open': open, 'clock': home.data['can']['clock'], 'projects': projects, 'day': today?.data}}, old: home.old || (today?.old ?? false));
  }

  Future<void> _clock(dynamic day, dynamic person, String way) async {
    final id = person['id'] as int, time = clock(DateTime.now());
    setState(() => _busy.add(id));
    try {
      final body = await Hub.of(context).send(
        '/field/attendance/clock',
        {'project_id': _project, 'user_id': id, 'direction': way, 'date': day['date'], 'time': time},
        label: 'Check-$way of ${person['name']}',
      );
      final arrived = person['clock_in'] == null;
      if (body == null) {
        person[way == 'in' ? 'clock_in' : 'clock_out'] = time;
        person['status'] ??= 'present';
      } else {
        for (final field in ['status', 'clock_in', 'clock_out']) {
          person[field] = body['data'][field];
        }
      }
      if (arrived && person['clock_in'] != null) {
        day['present'] += 1;
        day['absent'] = ((day['absent'] as int) - 1).clamp(0, 100000);
        day['rate'] = (day['present'] / (day['present'] + day['absent']) * 100).round();
      }
      if (mounted) say(context, body == null ? 'No connection: kept on this phone.' : '${person['name']} checked $way at ${person['clock_$way']}.');
    } catch (e) {
      if (mounted) say(context, e);
    }
    if (mounted) setState(() => _busy.remove(id));
  }

  static String _state(dynamic p) => p['clock_out'] != null ? 'Checked out' : p['clock_in'] != null ? 'Present' : switch (p['status'] as String?) {
    null => 'Not arrived',
    final s => s[0].toUpperCase() + s.substring(1).replaceAll('_', ' '),
  };

  @override
  Widget build(BuildContext context) => Page(
    title: 'Daily Attendance',
    onRefresh: () async => _loader.currentState?.reload(),
    child: Loader(key: _loader, load: _load, builder: _body),
  );

  Widget _body(BuildContext context, dynamic d) {
    if (!d['open']) return const Empty('Attendance is not open to you. Your administrator can change that.');
    final today = d['day'];
    if (today == null) return const Empty('You are not on an open project yet.');
    final people = today['people'] as List;
    final roles = {for (final p in people) p['job_title'] as String}.toList()..sort();
    if (!roles.contains(_role)) _role = '';
    final date = DateTime.parse(today['date'] as String);
    const days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
    Widget count(String label, Object value, CrossAxisAlignment side) => Column(crossAxisAlignment: side, children: [Text(label, style: Look.small), Text('$value', style: const TextStyle(fontSize: 22))]);

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      ProjectPicker(projects: d['projects'] as List, value: _project, onPick: (id) { _project = id; _loader.currentState?.reload(); }),
      const SizedBox(height: 12),
      Panel(
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [const Icon(Icons.calendar_today_outlined, size: 17, color: Look.soft), const SizedBox(width: 8), Text('${days[date.weekday - 1]} ${day(today['date'] as String)}')]),
          Row(crossAxisAlignment: CrossAxisAlignment.end, children: [
            Expanded(child: count('Not here', today['absent'] as int, CrossAxisAlignment.start)),
            Gauge(today['rate'] as num),
            Expanded(child: count('On site', today['present'] as int, CrossAxisAlignment.end)),
          ]),
        ]),
      ),
      Chips(items: {'': 'Everyone', for (final r in roles) r: r}, value: _role, onPick: (v) => setState(() => _role = v)),
      if (people.isEmpty) const Empty('No one is on this project yet.'),
      for (final p in people.where((p) => _role.isEmpty || p['job_title'] == _role))
        Panel(
          child: Column(children: [
            Row(children: [
              Avatar(p['name'] as String),
              const SizedBox(width: 10),
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(p['name'] as String, style: const TextStyle(fontSize: 16)), Text(p['job_title'] as String, style: Look.small)])),
              Tag(_state(p)),
            ]),
            const SizedBox(height: 12),
            Row(children: [
              Expanded(child: p['clock_in'] != null ? _Done('In ${p['clock_in']}') : OutlinedButton(onPressed: !d['clock'] || _busy.contains(p['id']) ? null : () => _clock(today, p, 'in'), child: const Text('Check in'))),
              const SizedBox(width: 12),
              Expanded(
                child: p['clock_out'] != null
                    ? _Done('Out ${p['clock_out']}')
                    : TextButton(
                        style: TextButton.styleFrom(backgroundColor: Look.bg, minimumSize: const Size.fromHeight(50)),
                        onPressed: !d['clock'] || p['clock_in'] == null || _busy.contains(p['id']) ? null : () => _clock(today, p, 'out'),
                        child: const Text('Check out'),
                      ),
              ),
            ]),
          ]),
        ),
    ]);
  }
}

class _Done extends StatelessWidget {
  const _Done(this.text);
  final String text;
  @override
  Widget build(BuildContext context) => Container(
    constraints: const BoxConstraints(minHeight: 50), alignment: Alignment.center,
    decoration: const BoxDecoration(color: Look.lime, borderRadius: Look.radius),
    child: Text(text, style: const TextStyle(color: Look.ink, fontWeight: FontWeight.w500)),
  );
}
