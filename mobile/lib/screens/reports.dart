import 'package:material_ui/material_ui.dart' hide Page;

import '../theme.dart';
import '../widgets.dart';

class ReportsScreen extends StatefulWidget {
  const ReportsScreen({super.key});
  @override
  State<ReportsScreen> createState() => _ReportsScreenState();
}

class _ReportsScreenState extends State<ReportsScreen> {
  final _loader = GlobalKey<LoaderState>();
  @override
  Widget build(BuildContext context) => Page(
    title: 'Site reports',
    onRefresh: () async => _loader.currentState?.reload(),
    child: Loader(
      key: _loader,
      load: (api) => api.get('/field/reports', {'per_page': '50'}),
      builder: (context, d) => Column(children: [
        if ((d as List).isEmpty) const Empty('No site reports yet.'),
        for (final r in d)
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Row(children: [
                Expanded(child: Text(day(r['date'] as String), style: const TextStyle(fontSize: 17))),
                Text(r['approved'] ? 'Approved' : 'Waiting for approval', style: TextStyle(fontSize: 13, color: r['approved'] ? Look.green : Look.soft)),
              ]),
              Text(joined([r['project'], r['by'], r['weather'], if (r['workers'] > 0) '${r['workers']} workers']), style: Look.small),
              const SizedBox(height: 8),
              Text(r['notes'] as String? ?? ''),
              if (r['issue'] != null) Padding(padding: const EdgeInsets.only(top: 6), child: Text('Issue: ${r['issue']}', style: const TextStyle(color: Look.orange))),
              if ((r['photos'] as List).isNotEmpty)
                Padding(
                  padding: const EdgeInsets.only(top: 10),
                  child: GridView.count(
                    crossAxisCount: 3, crossAxisSpacing: 8, mainAxisSpacing: 8, shrinkWrap: true, padding: EdgeInsets.zero, physics: const NeverScrollableScrollPhysics(),
                    children: [for (final url in r['photos'] as List) _Photo(url as String)],
                  ),
                ),
            ]),
          ),
      ]),
    ),
  );
}

class _Photo extends StatelessWidget {
  const _Photo(this.url);
  final String url;
  static Widget _missing(BuildContext context, Object error, StackTrace? stack) => const ColoredBox(color: Look.inset, child: Icon(Icons.image_not_supported_outlined, color: Look.soft));
  @override
  Widget build(BuildContext context) => Semantics(
    button: true, label: 'Open photo',
    child: GestureDetector(
      onTap: () => open(context, Scaffold(
        backgroundColor: Colors.black,
        appBar: AppBar(backgroundColor: Colors.black),
        body: InteractiveViewer(maxScale: 5, child: Center(child: Image.network(url, errorBuilder: _missing))),
      )),
      child: ClipRRect(borderRadius: Look.radius, child: Image.network(url, fit: BoxFit.cover, cacheWidth: 360, errorBuilder: _missing)),
    ),
  );
}
