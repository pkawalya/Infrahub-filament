import 'dart:math';

import 'package:material_ui/material_ui.dart' hide Page;

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';

class MaterialsScreen extends StatefulWidget {
  const MaterialsScreen({super.key});
  @override
  State<MaterialsScreen> createState() => _MaterialsScreenState();
}

class _MaterialsScreenState extends State<MaterialsScreen> {
  final _loader = GlobalKey<LoaderState>();

  Future<Loaded> _load(Api api) async {
    final (stock, home) = (await api.get('/field/materials'), await api.get('/field/home'));
    return Loaded({'data': {'stock': stock.data, 'ask': home.data['can']['request_material'], 'projects': ProjectPicker.openOnes(home.data)}}, old: stock.old);
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Materials',
    onRefresh: () async => _loader.currentState?.reload(),
    child: Loader(key: _loader, load: _load, builder: _body),
  );

  Widget _body(BuildContext context, dynamic d) {
    final stock = d['stock'], items = stock['items'] as List;
    Widget figure(String label, Object value) => Expanded(child: Panel(child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [Text(label, style: Look.small), const SizedBox(height: 4), SizedBox(height: 30, child: FittedBox(fit: BoxFit.scaleDown, alignment: Alignment.centerLeft, child: Text('$value', style: const TextStyle(fontSize: 22))))])));

    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      Row(children: [
        figure('Total items', stock['total_items'] as int),
        const SizedBox(width: 12),
        stock['total_value'] != null ? figure('Total value', stock['total_value'] as String) : figure('Low on stock', stock['low_stock'] as int),
      ]),
      const Padding(padding: EdgeInsets.only(top: 6, bottom: 10), child: Text('Inventory list', style: Look.heading)),
      if (items.isEmpty) const Empty('No materials in stock lists yet.'),
      for (final i in items)
        Panel(
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            Row(children: [
              Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(i['name'] as String, style: const TextStyle(fontSize: 17)), if (i['supplier'] != null) Text(i['supplier'] as String, style: Look.small)])),
              const SizedBox(width: 8),
              Text(i['low'] ? 'Low stock' : 'In stock', style: TextStyle(color: i['low'] ? Look.orange : Look.green)),
            ]),
            const SizedBox(height: 10),
            Row(children: [
              Expanded(child: Text('${i['in_stock']} ${i['unit']}${i['reserved'] > 0 ? ', ${i['reserved']} reserved' : ''}', style: Look.small)),
              if (i['unit_cost'] != null) Text('${i['unit_cost']} each', style: Look.small),
            ]),
            const SizedBox(height: 6),
            Bars((i['in_stock'] as int) / [i['in_stock'] as int, (i['reorder_level'] as int) * 2, 1].reduce(max) * 100, bad: i['low'] as bool, height: 26, label: '${i['in_stock']} in stock'),
            if (d['ask'] && (d['projects'] as List).isNotEmpty) ...[
              const SizedBox(height: 12),
              OutlinedButton(
                onPressed: () => showModalBottomSheet<void>(context: context, isScrollControlled: true, useSafeArea: true, builder: (_) => _Ask(item: i, projects: d['projects'] as List, page: this.context)),
                child: const Text('Request more'),
              ),
            ],
          ]),
        ),
    ]);
  }
}

class _Ask extends StatefulWidget {
  const _Ask({required this.item, required this.projects, required this.page});
  final dynamic item;
  final List projects;
  final BuildContext page;
  @override
  State<_Ask> createState() => _AskState();
}

class _AskState extends State<_Ask> {
  final _form = GlobalKey<FormState>();
  final _quantity = TextEditingController(), _purpose = TextEditingController();
  late int? _project = ProjectPicker.first(Hub.of(context), widget.projects);
  DateTime? _date;
  bool _busy = false;

  @override
  void dispose() {
    _quantity.dispose();
    _purpose.dispose();
    super.dispose();
  }

  Future<void> _send() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final body = await Hub.of(context).send(
        '/field/requisitions',
        {'project_id': _project, 'product_id': widget.item['id'], 'quantity': _quantity.text.trim(), 'purpose': _purpose.text.trim(), 'required_date': _date == null ? null : iso(_date!)},
        label: 'Request for ${widget.item['name']}',
      );
      if (!mounted || !widget.page.mounted) return;
      Navigator.pop(context);
      say(widget.page, body == null ? 'No connection: kept on this phone.' : '${body['message']}.');
    } catch (e) {
      if (!mounted || !widget.page.mounted) return;
      Navigator.pop(context);
      say(widget.page, e);
    }
  }

  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    padding: EdgeInsets.fromLTRB(16, 22, 16, 22 + MediaQuery.viewInsetsOf(context).bottom),
    child: Form(
      key: _form,
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, mainAxisSize: MainAxisSize.min, children: [
        Text('Request ${widget.item['name']}', style: Look.heading),
        const SizedBox(height: 16),
        ProjectPicker(projects: widget.projects, value: _project, onPick: (id) => _project = id),
        const SizedBox(height: 12),
        TextFormField(
          controller: _quantity, keyboardType: TextInputType.number, decoration: InputDecoration(labelText: 'Quantity (${widget.item['unit']})'),
          validator: (v) => (int.tryParse(v?.trim() ?? '') ?? 0) < 1 ? 'Enter a whole number.' : null,
        ),
        const SizedBox(height: 12),
        TextFormField(controller: _purpose, maxLength: 255, decoration: const InputDecoration(labelText: 'What is it for?', hintText: 'e.g. Slab, Block B', counterText: ''), validator: (v) => (v ?? '').trim().isEmpty ? 'Say what it is for.' : null),
        const SizedBox(height: 12),
        OutlinedButton.icon(
          icon: const Icon(Icons.calendar_today_outlined, size: 18),
          label: Text(_date == null ? 'Needed by (optional)' : 'Needed by ${day(iso(_date!))}'),
          onPressed: () async {
            final now = DateTime.now();
            final picked = await showDatePicker(context: context, firstDate: now, lastDate: DateTime(now.year + 3), initialDate: _date ?? now);
            if (picked != null && mounted) setState(() => _date = picked);
          },
        ),
        const SizedBox(height: 16),
        FilledButton(onPressed: _busy ? null : _send, child: Text(_busy ? 'Sending…' : 'Send request')),
        TextButton(onPressed: () => Navigator.pop(context), child: const Text('Cancel')),
      ]),
    ),
  );
}
