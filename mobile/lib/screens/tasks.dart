import 'package:material_ui/material_ui.dart' hide Page;

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class TasksScreen extends StatefulWidget {
  const TasksScreen({super.key, this.project, this.mine = false, this.status = ''});
  final int? project;
  final bool mine;
  final String status;
  @override
  State<TasksScreen> createState() => _TasksScreenState();
}

class _TasksScreenState extends State<TasksScreen> {
  late String _status = widget.status, _whose = widget.mine ? '1' : '';
  String _search = '';
  bool _searching = false;
  int _pages = 1;
  final _loader = GlobalKey<LoaderState>();

  void _pick(VoidCallback change) {
    setState(() { change(); _pages = 1; });
    _loader.currentState?.reload();
  }

  /// All the pages opened so far, so saving or refreshing keeps the place in the list.
  Future<Loaded> _load(Api api) async {
    final rows = [];
    var more = false, old = false;
    for (var page = 1; page <= _pages; page++) {
      final part = await api.get('/field/tasks', {
        'status': _status, 'mine': _whose, 'search': _search, 'page': '$page', if (widget.project != null) 'project_id': '${widget.project}',
      });
      rows.addAll(part.data as List);
      more = part.body['meta']['current_page'] < part.body['meta']['last_page'];
      old = old || part.old;
      if (!more) break;
    }
    final home = await api.get('/field/home');
    return Loaded({'data': {'rows': rows, 'more': more, 'change': home.data['can']['update_tasks']}}, old: old);
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Tasks',
    action: Square(
      icon: _searching ? Icons.close : Icons.search, label: _searching ? 'Close search' : 'Search',
      onTap: () => _searching && _search.isNotEmpty ? _pick(() { _searching = false; _search = ''; }) : setState(() => _searching = !_searching),
    ),
    onRefresh: () async => _loader.currentState?.reload(),
    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (_searching)
        Padding(
          padding: const EdgeInsets.only(bottom: 12),
          child: TextField(autofocus: true, textInputAction: TextInputAction.search, decoration: const InputDecoration(hintText: 'Search tasks'), onSubmitted: (v) => _pick(() => _search = v.trim())),
        ),
      Chips(items: const {'': 'All', 'pending': 'Pending', 'in_progress': 'In progress', 'done': 'Completed', 'overdue': 'Overdue'}, value: _status, onPick: (v) => _pick(() => _status = v)),
      Chips(items: const {'': 'Everyone', '1': 'Mine'}, value: _whose, onPick: (v) => _pick(() => _whose = v)),
      Loader(
        key: _loader, load: _load,
        builder: (context, d) => Column(children: [
          if ((d['rows'] as List).isEmpty) const Empty('No tasks here.'),
          for (final t in d['rows'] as List) TaskCard(t, onTap: () => _openTask(t, d['change'] as bool)),
          if (d['more']) TextButton(onPressed: () { _pages++; _loader.currentState?.reload(); }, child: const Text('Show more')),
        ]),
      ),
    ]),
  );

  Future<void> _openTask(dynamic task, bool change) async {
    final progress = await showModalBottomSheet<int>(context: context, isScrollControlled: true, useSafeArea: true, builder: (_) => _TaskSheet(task, change: change));
    if (progress == null || !mounted) return;
    try {
      final body = await Hub.of(context).send('/field/tasks/${task['id']}/progress', {'progress': progress}, label: 'Progress on “${task['title']}”');
      if (!mounted) return;
      if (body == null) {
        setState(() => task['progress'] = progress);
      } else {
        await _loader.currentState?.reload();
      }
      if (mounted) say(context, body == null ? 'No connection: kept on this phone.' : 'Progress saved.');
    } catch (e) {
      if (mounted) say(context, e);
    }
  }
}

class TaskCard extends StatelessWidget {
  const TaskCard(this.t, {super.key, required this.onTap});
  final dynamic t;
  final VoidCallback onTap;
  @override
  Widget build(BuildContext context) {
    final priority = t['priority'] as String, progress = t['progress'] as int;
    final date = t['due_date'] as String?;
    return Panel(
      onTap: onTap,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Row(children: [
          Expanded(child: Text('${priority[0].toUpperCase()}${priority.substring(1)} priority', style: TextStyle(color: Look.priority(priority), fontSize: 14))),
          Text(progress > 0 ? 'Completed $progress%' : t['status_label'] as String, style: Look.small),
        ]),
        const SizedBox(height: 6),
        Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Expanded(flex: 3, child: Text(t['title'] as String, style: const TextStyle(fontSize: 17))),
          const SizedBox(width: 12),
          Expanded(flex: 2, child: Bars(progress, count: 18)),
        ]),
        const SizedBox(height: 12),
        Row(children: [
          Avatar(t['assignee'] as String?),
          const SizedBox(width: 10),
          Expanded(
            child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
              Text(t['assignee'] as String? ?? 'No one yet'),
              Text('${t['assignee_role'] ?? t['project'] ?? ''}', style: Look.small, maxLines: 1, overflow: TextOverflow.ellipsis),
            ]),
          ),
          const SizedBox(width: 8),
          Icon(Icons.calendar_today_outlined, size: 15, color: t['overdue'] ? Look.orange : Look.soft),
          const SizedBox(width: 6),
          Text(date == null ? 'No date' : date == iso(DateTime.now()) ? 'Today' : day(date), style: TextStyle(fontSize: 14, color: t['overdue'] ? Look.orange : Look.soft)),
        ]),
      ]),
    );
  }
}

class _TaskSheet extends StatefulWidget {
  const _TaskSheet(this.task, {required this.change});
  final dynamic task;
  final bool change;
  @override
  State<_TaskSheet> createState() => _TaskSheetState();
}

class _TaskSheetState extends State<_TaskSheet> {
  late double _progress = (widget.task['progress'] as int).toDouble();
  @override
  Widget build(BuildContext context) {
    final t = widget.task;
    return SingleChildScrollView(
      padding: const EdgeInsets.fromLTRB(16, 22, 16, 22),
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
        Text(t['title'] as String, style: Look.heading),
        Text(joined([t['project'], if (t['due_date'] != null) 'Due ${day(t['due_date'] as String)}', t['assignee']]), style: Look.small),
        if (t['description'] != null) Padding(padding: const EdgeInsets.only(top: 10), child: Text(t['description'] as String)),
        if (widget.change) ...[
          const SizedBox(height: 16),
          Text('Progress: ${_progress.round()}%'),
          Slider(value: _progress, max: 100, divisions: 20, label: '${_progress.round()}%', onChanged: (v) => setState(() => _progress = v)),
          FilledButton(onPressed: () => Navigator.pop(context, _progress.round()), child: const Text('Save progress')),
        ],
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Close')),
      ]),
    );
  }
}
