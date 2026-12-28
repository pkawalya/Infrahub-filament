import 'dart:async';
import 'dart:typed_data';

import 'package:material_ui/material_ui.dart' hide Page;
import 'package:image_picker/image_picker.dart';

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';
import 'reports.dart';

/// The daily site report. What is typed and photographed is kept as a draft until it is sent.
class ReportScreen extends StatefulWidget {
  const ReportScreen({super.key, this.project});
  final int? project;
  @override
  State<ReportScreen> createState() => _ReportScreenState();
}

class _ReportScreenState extends State<ReportScreen> {
  static const _max = 10;
  final _notes = TextEditingController(), _issue = TextEditingController(), _workers = TextEditingController();
  final _photos = <Uint8List>[];
  String? _weather, _savedAt;
  bool _hasIssue = false, _busy = false, _restored = false;
  int? _project;
  Timer? _later;
  late final Api _api = Hub.of(context);

  @override
  void didChangeDependencies() {
    super.didChangeDependencies();
    if (_restored) return;
    _restored = true;
    final d = _api.pref('draft') as Map?;
    if (d == null) return;
    _notes.text = d['notes'] as String? ?? '';
    _issue.text = d['issue'] as String? ?? '';
    _workers.text = d['workers'] as String? ?? '';
    _weather = d['weather'] as String?;
    _hasIssue = _issue.text.isNotEmpty;
    _photos.addAll((d['photos'] as List).cast());
    _savedAt = d['at'] as String?;
  }

  @override
  void dispose() {
    if (_later?.isActive ?? false) _keep();
    _later?.cancel();
    for (final c in [_notes, _issue, _workers]) {
      c.dispose();
    }
    super.dispose();
  }

  void _changed() {
    _later?.cancel();
    _later = Timer(const Duration(milliseconds: 700), () {
      _keep();
      if (mounted) setState(() {});
    });
  }

  void _keep() {
    final empty = _notes.text.isEmpty && _issue.text.isEmpty && _workers.text.isEmpty && _photos.isEmpty;
    _savedAt = empty ? null : clock(DateTime.now());
    _api.setPref('draft', empty ? null : {'notes': _notes.text, 'issue': _issue.text, 'workers': _workers.text, 'weather': _weather, 'photos': [..._photos], 'at': _savedAt});
  }

  Future<void> _addPhotos() async {
    final source = await showModalBottomSheet<ImageSource>(
      context: context,
      builder: (context) => SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(16),
          child: Column(mainAxisSize: MainAxisSize.min, children: [
            FilledButton.icon(icon: const Icon(Icons.photo_camera_outlined), onPressed: () => Navigator.pop(context, ImageSource.camera), label: const Text('Take a photo')),
            const SizedBox(height: 10),
            OutlinedButton.icon(icon: const Icon(Icons.photo_library_outlined), onPressed: () => Navigator.pop(context, ImageSource.gallery), label: const Text('Choose from the phone')),
          ]),
        ),
      ),
    );
    if (source == null) return;
    try {
      // Smaller pictures: quick to send from a site.
      final picker = ImagePicker();
      final files = source == ImageSource.camera
          ? [?await picker.pickImage(source: source, maxWidth: 1600, maxHeight: 1600, imageQuality: 80)]
          : await picker.pickMultiImage(maxWidth: 1600, maxHeight: 1600, imageQuality: 80);
      for (final file in files.take(_max - _photos.length)) {
        _photos.add(await file.readAsBytes());
      }
      _keep();
      if (mounted) setState(() {});
    } catch (_) {
      if (mounted) say(context, 'Could not open the camera or photos. Check that InfraHub is allowed to use them in your phone settings.');
    }
  }

  Future<void> _submit(String projectName) async {
    if (_notes.text.trim().isEmpty) return say(context, 'Write what was done today.');
    if (_hasIssue && _issue.text.trim().isEmpty) return say(context, 'Describe the issue, or switch it off.');
    setState(() => _busy = true);
    try {
      final body = await _api.send(
        '/field/reports',
        {'project_id': _project, 'date': iso(DateTime.now()), 'notes': _notes.text.trim(), 'weather': _weather, 'workers': _workers.text, 'issue': _hasIssue ? _issue.text.trim() : null},
        label: 'Site report for $projectName', photos: [..._photos],
      );
      _later?.cancel();
      for (final c in [_notes, _issue, _workers]) {
        c.clear();
      }
      _photos.clear();
      _weather = null;
      _hasIssue = false;
      _keep();
      if (mounted) say(context, body == null ? 'No connection: the report is kept on this phone and will be sent later.' : 'Report sent.');
    } catch (e) {
      if (mounted) say(context, e);
    }
    if (mounted) setState(() => _busy = false);
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Daily Site Report',
    action: TextButton(style: TextButton.styleFrom(backgroundColor: Look.card, padding: const EdgeInsets.symmetric(horizontal: 14)), onPressed: () => open(context, const ReportsScreen()), child: const Text('Sent')),
    child: Loader(load: (api) => api.get('/field/home'), builder: _form),
  );

  Widget _form(BuildContext context, dynamic home) {
    if (!home['can']['send_report']) return const Empty('Site reports are not open to you. Your administrator can change that.');
    final projects = ProjectPicker.openOnes(home);
    if (projects.isEmpty) return const Empty('You are not on an open project yet.');
    _project ??= ProjectPicker.first(_api, projects, widget.project);
    final weather = (home['weather'] as Map).cast<String, dynamic>();
    const gap = SizedBox(height: 16);

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (_savedAt != null)
        Container(
          padding: const EdgeInsets.all(14), margin: const EdgeInsets.only(bottom: 14),
          decoration: const BoxDecoration(color: Look.lime, borderRadius: Look.radius),
          child: Row(children: [
            const Icon(Icons.edit_note, color: Look.ink),
            const SizedBox(width: 10),
            Expanded(child: Text('Draft saved at $_savedAt. It stays on this phone until you submit it.', style: const TextStyle(color: Look.ink))),
          ]),
        ),
      ProjectPicker(projects: projects, value: _project, onPick: (id) => setState(() => _project = id)),
      const SizedBox(height: 20),
      Row(children: [const Expanded(child: Text('Site photos', style: Look.heading)), if (_photos.isNotEmpty) Text('${_photos.length} of $_max', style: Look.small)]),
      const SizedBox(height: 10),
      GridView.count(
        crossAxisCount: 3, crossAxisSpacing: 8, mainAxisSpacing: 8, shrinkWrap: true, padding: EdgeInsets.zero, physics: const NeverScrollableScrollPhysics(),
        children: [
          for (final (i, p) in _photos.indexed)
            Stack(fit: StackFit.expand, children: [
              ClipRRect(borderRadius: Look.radius, child: Image.memory(p, fit: BoxFit.cover, cacheWidth: 360, semanticLabel: 'Photo ${i + 1}')),
              Positioned(
                top: 0, right: 0,
                child: IconButton(
                  tooltip: 'Remove photo ${i + 1}', icon: const CircleAvatar(radius: 14, backgroundColor: Colors.black54, child: Icon(Icons.close, size: 17, color: Colors.white)),
                  onPressed: () => setState(() { _photos.removeAt(i); _keep(); }),
                ),
              ),
            ]),
          if (_photos.length < _max)
            Semantics(
              button: true,
              child: InkWell(
                onTap: _addPhotos, borderRadius: Look.radius,
                child: const DecoratedBox(
                  decoration: BoxDecoration(borderRadius: Look.radius, border: Border.fromBorderSide(BorderSide(color: Look.lime))),
                  child: Padding(
                    padding: EdgeInsets.all(8),
                    child: FittedBox(fit: BoxFit.scaleDown, child: Column(children: [Icon(Icons.add_a_photo_outlined, color: Look.lime), SizedBox(height: 6), Text('Add photos', style: TextStyle(color: Look.lime, fontSize: 13))])),
                  ),
                ),
              ),
            ),
        ],
      ),
      const SizedBox(height: 22),
      const Text('Add notes', style: Look.heading),
      const SizedBox(height: 10),
      TextField(controller: _notes, minLines: 4, maxLines: 10, maxLength: 10000, buildCounter: _noCounter, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(hintText: 'What was done today?'), onChanged: (_) => _changed()),
      gap,
      DropdownButtonFormField<String?>(
        key: ValueKey(_weather == null), initialValue: weather.containsKey(_weather) ? _weather : null, isExpanded: true, dropdownColor: Look.inset, decoration: const InputDecoration(labelText: 'Weather'),
        items: [for (final w in weather.entries) DropdownMenuItem(value: w.key, child: Text('${w.value}'))],
        onChanged: (v) => setState(() { _weather = v; _changed(); }),
      ),
      gap,
      TextField(controller: _workers, keyboardType: TextInputType.number, decoration: const InputDecoration(labelText: 'Workers on site'), onChanged: (_) => _changed()),
      gap,
      Material(
        color: Look.card, borderRadius: Look.radius,
        child: SwitchListTile(title: const Text('Report an issue or delay'), value: _hasIssue, onChanged: (v) => setState(() => _hasIssue = v)),
      ),
      if (_hasIssue) ...[
        const SizedBox(height: 10),
        TextField(controller: _issue, minLines: 2, maxLines: 6, maxLength: 5000, buildCounter: _noCounter, textCapitalization: TextCapitalization.sentences, decoration: const InputDecoration(hintText: 'What is the problem?'), onChanged: (_) => _changed()),
      ],
      const SizedBox(height: 22),
      FilledButton(onPressed: _busy ? null : () => _submit(projects.firstWhere((p) => p['id'] == _project)['name'] as String), child: Text(_busy ? 'Sending…' : 'Submit')),
    ]);
  }

  static Widget? _noCounter(BuildContext context, {required int currentLength, required bool isFocused, required int? maxLength}) => null;
}
