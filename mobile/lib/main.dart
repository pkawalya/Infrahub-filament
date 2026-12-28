import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:material_ui/material_ui.dart';
import 'package:flutter/services.dart';
import 'package:hive_ce_flutter/hive_flutter.dart';

import 'api.dart';
import 'screens/shell.dart';
import 'screens/welcome.dart';
import 'theme.dart';
import 'widgets.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  LicenseRegistry.addLicense(() async* {
    yield LicenseEntryWithLineBreaks(['Outfit'], await rootBundle.loadString('assets/fonts/OFL.txt'));
  });
  await Hive.initFlutter('infrahub');
  final api = Api();
  await api.start();
  runApp(InfraHubApp(api: api));
}

class InfraHubApp extends StatefulWidget {
  const InfraHubApp({super.key, required this.api});
  final Api api;
  @override
  State<InfraHubApp> createState() => _InfraHubAppState();
}

class _InfraHubAppState extends State<InfraHubApp> with WidgetsBindingObserver {
  final _navigator = GlobalKey<NavigatorState>();
  late bool _signedIn = widget.api.signedIn;
  late final Timer _timer;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    widget.api.addListener(_changed);
    // Kept work goes out when the app opens, comes back to the front, and every half minute.
    _timer = Timer.periodic(const Duration(seconds: 30), (_) {
      if (widget.api.unsent.isNotEmpty) widget.api.flush();
    });
    widget.api.flush();
  }

  @override
  void dispose() {
    _timer.cancel();
    widget.api.removeListener(_changed);
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) widget.api.flush();
  }

  void _changed() {
    if (_signedIn == widget.api.signedIn) return;
    _navigator.currentState?.popUntil((route) => route.isFirst);
    setState(() => _signedIn = widget.api.signedIn);
  }

  @override
  Widget build(BuildContext context) => Hub(
    api: widget.api,
    child: MaterialApp(
      title: 'InfraHub', debugShowCheckedModeBanner: false, theme: Look.theme(), navigatorKey: _navigator,
      builder: (context, child) => AnnotatedRegion(value: SystemUiOverlayStyle.light, child: Background(child: child!)),
      home: _signedIn ? Shell(key: ValueKey(widget.api.user?['id'])) : const Welcome(),
    ),
  );
}
