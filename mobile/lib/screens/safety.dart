import 'package:material_ui/material_ui.dart' hide Page;

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class SafetyScreen extends StatefulWidget {
  const SafetyScreen({super.key});
  @override
  State<SafetyScreen> createState() => _SafetyScreenState();
}

class _SafetyScreenState extends State<SafetyScreen> {
  final _loader = GlobalKey<LoaderState>();

  Future<Loaded> _load(Api api) async {
    final (list, home) = (await api.get('/safety-incidents'), await api.get('/field/home'));
    return Loaded({'data': {'list': list.data, 'report': home.data['can']['report_safety'], 'projects': ProjectPicker.openOnes(home.data)}}, old: list.old);
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Safety',
    onRefresh: () async => _loader.currentState?.reload(),
    child: Loader(
      key: _loader, load: _load,
      builder: (context, d) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        if (d['report'] && (d['projects'] as List).isNotEmpty) ...[
          FilledButton.icon(
            icon: const Icon(Icons.warning_amber), label: const Text('Report a hazard'),
            onPressed: () async {
              await open(this.context, _Hazard(d['projects'] as List));
              await _loader.currentState?.reload();
            },
          ),
          const SizedBox(height: 16),
        ],
        if ((d['list'] as List).isEmpty) const Empty('Nothing reported.'),
        for (final i in d['list'] as List)
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Row(children: [
                Expanded(child: Text(_big(i['severity']), style: TextStyle(color: Look.priority(i['severity'] as String?), fontSize: 14))),
                Text(_big(i['status']), style: Look.small),
              ]),
              Text(i['title'] as String, style: const TextStyle(fontSize: 17)),
              Text(joined([i['incident_number'], i['project']?['name'], i['location'], day(i['incident_date'] as String?)]), style: Look.small),
            ]),
          ),
      ]),
    ),
  );

  static String _big(Object? v) {
    final s = '${v ?? ''}'.replaceAll('_', ' ');
    return s.isEmpty ? '' : s[0].toUpperCase() + s.substring(1);
  }
}

class _Hazard extends StatefulWidget {
  const _Hazard(this.projects);
  final List projects;
  @override
  State<_Hazard> createState() => _HazardState();
}

class _HazardState extends State<_Hazard> {
  final _form = GlobalKey<FormState>();
  final _title = TextEditingController(), _where = TextEditingController(), _details = TextEditingController();
  late int? _project = ProjectPicker.first(Hub.of(context), widget.projects);
  String _severity = 'medium';
  bool _busy = false;

  @override
  void dispose() {
    for (final c in [_title, _where, _details]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _send() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final body = await Hub.of(context).send(
        '/offline-sync/safety-incidents',
        {'cde_project_id': _project, 'title': _title.text.trim(), 'severity': _severity, 'location': _where.text.trim(), 'description': _details.text.trim(), 'incident_date': iso(DateTime.now())},
        label: 'Hazard “${_title.text.trim()}”',
      );
      if (!mounted) return;
      say(context, body == null ? 'No connection: kept on this phone. If anyone is in danger, call now.' : 'Hazard reported.');
      Navigator.pop(context);
    } catch (e) {
      if (!mounted) return;
      say(context, e);
      setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    const gap = SizedBox(height: 14);
    String? needed(String? v) => (v ?? '').trim().isEmpty ? 'Fill this in.' : null;
    return Page(
      title: 'Report a hazard',
      child: Form(
        key: _form,
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const SizedBox(height: 8),
          ProjectPicker(projects: widget.projects, value: _project, onPick: (id) => _project = id),
          gap,
          TextFormField(controller: _title, maxLength: 255, validator: needed, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(labelText: 'What is it?', hintText: 'e.g. Loose guardrail', counterText: '')),
          gap,
          const Text('How serious?'),
          const SizedBox(height: 8),
          Chips(items: const {'low': 'Low', 'medium': 'Medium', 'high': 'High', 'critical': 'Critical'}, value: _severity, onPick: (v) => setState(() => _severity = v)),
          TextFormField(controller: _where, maxLength: 255, decoration: const InputDecoration(labelText: 'Where?', counterText: '')),
          gap,
          TextFormField(controller: _details, validator: needed, minLines: 3, maxLines: 8, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(labelText: 'Details', alignLabelWithHint: true)),
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _send, child: Text(_busy ? 'Sending…' : 'Send')),
        ]),
      ),
    );
  }
}
