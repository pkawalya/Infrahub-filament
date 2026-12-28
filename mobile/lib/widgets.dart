import 'dart:math';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_svg/flutter_svg.dart';

import 'api.dart';
import 'theme.dart';

/// Gives every screen the one [Api].
class Hub extends InheritedNotifier<Api> {
  const Hub({super.key, required Api api, required super.child}) : super(notifier: api);
  static Api of(BuildContext context) => context.getInheritedWidgetOfExactType<Hub>()!.notifier!;
  static Api watch(BuildContext context) => context.dependOnInheritedWidgetOfExactType<Hub>()!.notifier!;
}

void say(BuildContext context, Object text) {
  if (!context.mounted) return;
  ScaffoldMessenger.of(context)
    ..hideCurrentSnackBar()
    ..showSnackBar(SnackBar(content: Text('$text')));
}

Future<T?> open<T>(BuildContext context, Widget screen) => Navigator.of(context).push<T>(MaterialPageRoute(builder: (_) => screen));

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
String iso(DateTime d) => '${d.year}-${'${d.month}'.padLeft(2, '0')}-${'${d.day}'.padLeft(2, '0')}';
String clock(DateTime d) => '${'${d.hour}'.padLeft(2, '0')}:${'${d.minute}'.padLeft(2, '0')}';
String day(String? date) {
  // A plain date stays as it is; a moment sent in UTC becomes the phone's day.
  final d = date == null ? null : DateTime.tryParse(date)?.toLocal();
  if (d == null) return '';
  return '${d.day} ${_months[d.month - 1]}${d.year == DateTime.now().year ? '' : ' ${d.year}'}';
}

String joined(List<Object?> parts) => parts.where((p) => p != null && '$p'.isNotEmpty).join(' · ');
String initials(String? name) => (name ?? '').trim().isEmpty ? '–' : name!.trim().split(RegExp(r'\s+')).take(2).map((w) => w.characters.first.toUpperCase()).join();

class Background extends StatelessWidget {
  const Background({super.key, required this.child});
  final Widget child;
  @override
  Widget build(BuildContext context) => DecoratedBox(
    decoration: const BoxDecoration(gradient: LinearGradient(begin: Alignment.topCenter, end: Alignment.bottomCenter, colors: [Look.bg, Look.bgDeep])),
    child: child,
  );
}

/// A page with the square back button and title of the design.
class Page extends StatelessWidget {
  const Page({super.key, required this.title, required this.child, this.action, this.onRefresh, this.controller});
  final String title;
  final Widget child;
  final Widget? action;
  final Future<void> Function()? onRefresh;
  final ScrollController? controller;

  @override
  Widget build(BuildContext context) {
    final list = ListView(
      controller: controller,
      physics: const AlwaysScrollableScrollPhysics(),
      keyboardDismissBehavior: ScrollViewKeyboardDismissBehavior.onDrag,
      padding: const EdgeInsets.fromLTRB(16, 0, 16, 24),
      children: [const Outbox(), child],
    );
    return Background(
      child: Scaffold(
        body: SafeArea(
          child: Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 600),
              child: Column(children: [
                Padding(
                  padding: const EdgeInsets.fromLTRB(16, 10, 16, 12),
                  child: Row(children: [
                    if (Navigator.of(context).canPop()) ...[
                      Square(icon: Icons.chevron_left, label: 'Back', onTap: () => Navigator.of(context).maybePop()),
                      const SizedBox(width: 12),
                    ],
                    Expanded(child: Semantics(header: true, child: Text(title, style: const TextStyle(fontSize: 20)))),
                    ?action,
                  ]),
                ),
                Expanded(child: onRefresh == null ? list : RefreshIndicator(onRefresh: onRefresh!, color: Look.ink, backgroundColor: Look.lime, child: list)),
              ]),
            ),
          ),
        ),
      ),
    );
  }
}

class Square extends StatelessWidget {
  const Square({super.key, required this.icon, required this.label, required this.onTap, this.dot = false});
  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final bool dot;
  @override
  Widget build(BuildContext context) => Semantics(
    button: true, label: label,
    child: Material(
      color: Look.card, borderRadius: Look.radius,
      child: InkWell(
        borderRadius: Look.radius, onTap: onTap,
        child: SizedBox(width: 46, height: 46, child: Stack(alignment: Alignment.center, children: [
          Icon(icon, size: 23),
          if (dot) const Positioned(top: 10, right: 10, child: CircleAvatar(radius: 4.5, backgroundColor: Look.orangeBar)),
        ])),
      ),
    ),
  );
}

class Panel extends StatelessWidget {
  const Panel({super.key, required this.child, this.onTap, this.gap = 12});
  final Widget child;
  final VoidCallback? onTap;
  final double gap;
  @override
  Widget build(BuildContext context) => Padding(
    padding: EdgeInsets.only(bottom: gap),
    child: Material(
      color: Look.card, borderRadius: Look.radius,
      child: InkWell(borderRadius: Look.radius, onTap: onTap, child: Padding(padding: const EdgeInsets.all(14), child: child)),
    ),
  );
}

class Tag extends StatelessWidget {
  const Tag(this.text, {super.key, this.color, this.background = Look.inset});
  final String text;
  final Color? color;
  final Color background;
  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 12, vertical: 7),
    decoration: BoxDecoration(color: background, borderRadius: Look.radius),
    child: Text(text, style: TextStyle(fontSize: 14, color: color)),
  );
}

class Avatar extends StatelessWidget {
  const Avatar(this.name, {super.key, this.color = Look.bg});
  final String? name;
  final Color color;
  @override
  Widget build(BuildContext context) => ExcludeSemantics(
    child: Container(
      width: 44, height: 44, alignment: Alignment.center,
      decoration: BoxDecoration(color: color, borderRadius: Look.radius),
      child: Text(initials(name), textScaler: TextScaler.noScaling, style: const TextStyle(fontWeight: FontWeight.w500)),
    ),
  );
}

/// The row of small bars that shows how far something is.
class Bars extends StatelessWidget {
  const Bars(this.percent, {super.key, this.count = 30, this.bad = false, this.height = 46, this.label});
  final num percent;
  final int count;
  final bool bad;
  final double height;
  final String? label;
  @override
  Widget build(BuildContext context) {
    final on = percent <= 0 ? 0 : max(1, (percent / 100 * count).round());
    return Semantics(
      label: label ?? '${percent.round()}%',
      child: SizedBox(
        height: height,
        child: Row(children: [
          for (var i = 0; i < count; i++)
            Expanded(child: Container(
              margin: EdgeInsets.only(right: i == count - 1 ? 0 : 3),
              color: i < on ? (bad ? Look.orangeBar : Look.lime) : Colors.white70,
            )),
        ]),
      ),
    );
  }
}

class Gauge extends StatelessWidget {
  const Gauge(this.percent, {super.key});
  final num percent;
  @override
  Widget build(BuildContext context) => Semantics(
    label: '$percent% here', excludeSemantics: true,
    child: CustomPaint(
      painter: _Arc(percent / 100),
      child: SizedBox(width: 150, height: 82, child: Align(alignment: Alignment.bottomCenter, child: Text('$percent%', textScaler: TextScaler.noScaling, style: const TextStyle(fontSize: 26)))),
    ),
  );
}

class _Arc extends CustomPainter {
  _Arc(this.part);
  final double part;
  @override
  void paint(Canvas canvas, Size size) {
    final box = Rect.fromCircle(center: Offset(size.width / 2, size.height - 4), radius: size.width / 2 - 6);
    final brush = Paint()..style = PaintingStyle.stroke..strokeWidth = 8;
    canvas.drawArc(box, pi, pi, false, brush..color = Colors.white30);
    canvas.drawArc(box, pi, pi * part.clamp(0, 1), false, brush..color = Look.lime);
  }

  @override
  bool shouldRepaint(_Arc old) => old.part != part;
}

class SitePicture extends StatelessWidget {
  const SitePicture({super.key, this.height = 240});
  final double height;
  @override
  Widget build(BuildContext context) => ExcludeSemantics(child: SvgPicture.asset('assets/images/site.svg', height: height, width: double.infinity));
}

class Chips extends StatelessWidget {
  const Chips({super.key, required this.items, required this.value, required this.onPick});
  final Map<String, String> items;
  final String value;
  final ValueChanged<String> onPick;
  @override
  Widget build(BuildContext context) => SingleChildScrollView(
    scrollDirection: Axis.horizontal,
    clipBehavior: Clip.none,
    padding: const EdgeInsets.only(bottom: 12),
    child: Row(children: [
      for (final MapEntry(:key, value: text) in items.entries)
        Padding(
          padding: const EdgeInsets.only(right: 8),
          child: Semantics(
            button: true, selected: key == value,
            child: Material(
              color: key == value ? Look.lime : Look.card, borderRadius: Look.radius,
              child: InkWell(
                borderRadius: Look.radius, onTap: () => onPick(key),
                child: Container(
                  constraints: const BoxConstraints(minHeight: 46), alignment: Alignment.center, padding: const EdgeInsets.symmetric(horizontal: 16),
                  child: Text(text, style: TextStyle(color: key == value ? Look.ink : Colors.white)),
                ),
              ),
            ),
          ),
        ),
    ]),
  );
}

class Empty extends StatelessWidget {
  const Empty(this.text, {super.key, this.onRetry});
  final String text;
  final VoidCallback? onRetry;
  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 36, horizontal: 16),
    child: Column(children: [
      Text(text, textAlign: TextAlign.center, style: const TextStyle(color: Look.soft)),
      if (onRetry != null) Padding(padding: const EdgeInsets.only(top: 12), child: TextButton(onPressed: onRetry, child: const Text('Try again'))),
    ]),
  );
}

/// What is still only on this phone, and what the server did not accept.
class Outbox extends StatelessWidget {
  const Outbox({super.key});
  @override
  Widget build(BuildContext context) {
    final api = Hub.watch(context);
    final waiting = api.unsent.where((i) => i.error == null).toList();
    const ink = TextStyle(color: Look.ink, fontFamily: 'Outfit', fontSize: 15);
    Widget note(List<Widget> children) => Container(
      width: double.infinity, margin: const EdgeInsets.only(bottom: 12), padding: const EdgeInsets.all(14),
      decoration: const BoxDecoration(color: Look.lime, borderRadius: Look.radius),
      child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: children),
    );
    return Column(children: [
      if (waiting.isNotEmpty)
        note([Text('${waiting.length == 1 ? '${waiting.first.label} is' : '${waiting.length} items are'} saved on this phone and will be sent when you are online.', style: ink)]),
      for (final item in api.unsent.where((i) => i.error != null))
        note([
          Text('${item.label} was not accepted. ${item.error}', style: ink),
          Wrap(children: [
            TextButton(style: TextButton.styleFrom(foregroundColor: Look.ink), onPressed: () => api.retry(item), child: const Text('Try again')),
            TextButton(
              style: TextButton.styleFrom(foregroundColor: Look.ink),
              onPressed: () async {
                if (await confirm(context, 'Delete this unsent item from the phone?', 'Delete')) await api.discard(item);
              },
              child: const Text('Delete it'),
            ),
          ]),
        ]),
    ]);
  }
}

Future<bool> confirm(BuildContext context, String question, String yes) async =>
    await showDialog<bool>(
      context: context,
      builder: (context) => AlertDialog(
        content: Text(question),
        actions: [
          TextButton(onPressed: () => Navigator.pop(context, false), child: const Text('Cancel')),
          TextButton(onPressed: () => Navigator.pop(context, true), child: Text(yes)),
        ],
      ),
    ) ??
    false;

/// Loads something, shows it, and offers a retry when that fails.
class Loader extends StatefulWidget {
  const Loader({super.key, required this.load, required this.builder});
  final Future<Loaded> Function(Api api) load;
  final Widget Function(BuildContext context, dynamic data) builder;
  @override
  State<Loader> createState() => LoaderState();
}

class LoaderState extends State<Loader> {
  Loaded? _result;
  Object? _problem;
  late final Api _api = Hub.of(context);
  int _turn = 0;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) {
      if (!mounted) return;
      _api.sent.addListener(reload);
      reload();
    });
  }

  @override
  void dispose() {
    _api.sent.removeListener(reload);
    super.dispose();
  }

  Future<void> reload() async {
    final turn = ++_turn;
    try {
      final result = await widget.load(_api);
      if (mounted && turn == _turn) setState(() { _result = result; _problem = null; });
    } catch (e) {
      if (mounted && turn == _turn) setState(() => _problem = e);
    }
  }

  @override
  Widget build(BuildContext context) {
    if (_result == null) {
      return _problem != null
          ? Empty('$_problem', onRetry: () { setState(() => _problem = null); reload(); })
          : const Padding(padding: EdgeInsets.all(48), child: Center(child: CircularProgressIndicator()));
    }
    return Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
      if (_result!.old || _problem != null)
        const Padding(padding: EdgeInsets.only(bottom: 10), child: Text('No connection: this is the copy from last time.', style: TextStyle(color: Look.amber, fontSize: 13))),
      widget.builder(context, _result!.data),
    ]);
  }
}

/// Which project a form is for; the last choice is remembered.
class ProjectPicker extends StatelessWidget {
  const ProjectPicker({super.key, required this.projects, required this.value, required this.onPick});
  final List projects;
  final int? value;
  final ValueChanged<int> onPick;

  static List openOnes(dynamic home) => (home['projects'] as List).where((p) => !['completed', 'cancelled'].contains(p['status'])).toList();
  static int? first(Api api, List projects, [int? wanted]) {
    final id = wanted ?? api.pref('project') as int?;
    return projects.any((p) => p['id'] == id) ? id : (projects.isEmpty ? null : projects.first['id'] as int);
  }

  @override
  Widget build(BuildContext context) => DropdownButtonFormField<int>(
    initialValue: value, isExpanded: true, dropdownColor: Look.inset,
    decoration: const InputDecoration(labelText: 'Project'),
    items: [for (final p in projects) DropdownMenuItem(value: p['id'] as int, child: Text(p['name'] as String, overflow: TextOverflow.ellipsis))],
    onChanged: (id) {
      if (id == null) return;
      Hub.of(context).setPref('project', id);
      onPick(id);
    },
  );
}
