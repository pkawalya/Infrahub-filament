import 'package:material_ui/material_ui.dart' hide Page;

import '../api.dart';
import '../theme.dart';
import '../widgets.dart';
import 'reports.dart';

class MeScreen extends StatelessWidget {
  const MeScreen({super.key});

  Future<void> _out(BuildContext context) async {
    final api = Hub.of(context), n = api.unsent.length;
    if (n > 0 && !await confirm(context, '$n ${n == 1 ? 'item has' : 'items have'} not been sent. ${n == 1 ? 'It stays' : 'They stay'} on this phone and will be sent the next time you log in here.', 'Log out')) return;
    await api.signOut();
  }

  @override
  Widget build(BuildContext context) {
    Widget link(String text, VoidCallback onTap) => Panel(onTap: onTap, child: Row(children: [Expanded(child: Text(text)), const Icon(Icons.chevron_right, size: 20)]));
    return Page(
      title: 'Me',
      child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
        Loader(
          load: (api) => api.get('/field/home'),
          builder: (context, d) => Panel(
            child: Row(children: [
              Avatar(d['user']['name'] as String),
              const SizedBox(width: 12),
              Expanded(
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(d['user']['name'] as String, style: const TextStyle(fontSize: 18)),
                  Text(joined([d['user']['job_title'], d['user']['company']]), style: Look.small),
                  Text(d['user']['email'] as String, style: Look.small),
                ]),
              ),
            ]),
          ),
        ),
        link('Notifications', () => open(context, const NotificationsScreen())),
        link('Site reports', () => open(context, const ReportsScreen())),
        link('Licences', () => showLicensePage(context: context, applicationName: 'InfraHub')),
        const SizedBox(height: 6),
        FilledButton(style: FilledButton.styleFrom(backgroundColor: Look.black, foregroundColor: Colors.white), onPressed: () => _out(context), child: const Text('Log out')),
        if (server != 'https://infrahub.click') Padding(padding: const EdgeInsets.only(top: 14), child: Text('Connected to $server', textAlign: TextAlign.center, style: Look.small)),
      ]),
    );
  }
}

class NotificationsScreen extends StatelessWidget {
  const NotificationsScreen({super.key});

  static Future<Loaded> _load(Api api) async {
    final list = await api.get('/field/notifications');
    if (!list.old && (list.data as List).any((n) => !n['read'])) {
      try {
        await api.markNotificationsRead();
      } catch (_) {/* they stay marked as new */}
    }
    return list;
  }

  @override
  Widget build(BuildContext context) => Page(
    title: 'Notifications',
    child: Loader(
      load: _load,
      builder: (context, d) => Column(children: [
        if ((d as List).isEmpty) const Empty('No notifications.'),
        for (final n in d)
          Panel(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              Row(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Expanded(child: Text(n['title'] as String, style: const TextStyle(fontSize: 16))),
                if (!n['read']) const Text('New', style: TextStyle(color: Look.green, fontSize: 13)),
              ]),
              if ((n['body'] as String).isNotEmpty) Text(n['body'] as String),
              Text(_when(n['at'] as String?), style: Look.small),
            ]),
          ),
      ]),
    ),
  );

  static String _when(String? at) {
    final d = at == null ? null : DateTime.parse(at).toLocal();
    return d == null ? '' : '${day(iso(d))}, ${clock(d)}';
  }
}
