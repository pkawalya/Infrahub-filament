import 'dart:convert';
import 'dart:io';
import 'dart:typed_data';

import 'package:material_ui/material_ui.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:hive_ce/hive.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:infrahub/api.dart';
import 'package:infrahub/main.dart';
import 'package:infrahub/widgets.dart' show day;

class _Memory implements Vault {
  final kept = <String, String>{};
  @override
  Future<String?> read(String key) async => kept[key];
  @override
  Future<void> write(String key, String? value) async => value == null ? kept.remove(key) : kept[key] = value;
}

/// A stand-in for the server.
class _Server {
  bool down = false;
  int? answer; // forces this status for anything sent
  final keys = <String>[];
  final paths = <String>[];

  http.Client get client => MockClient((request) async {
    if (down) throw const SocketException('down');
    final path = request.url.path.replaceFirst('/api/v1', '');
    http.Response json(Object body, [int status = 200]) => http.Response.bytes(utf8.encode(jsonEncode(body)), status);
    if (path == '/auth/login') {
      return request.body.contains('right')
          ? json({'data': {'token': 't', 'user': {'id': 7, 'name': 'Alex Okello'}}})
          : json({'message': 'x', 'errors': {'email': ['bad']}}, 422);
    }
    if (request.method == 'POST') {
      paths.add(path);
      keys.add(request.headers['X-Idempotency-Key'] ?? '');
      if (answer != null) return json({'message': 'Not accepted'}, answer!);
      return json({'message': 'ok', 'data': {'id': '21', 'clock_in': '07:30', 'clock_out': paths.length > 1 ? '16:00' : null, 'status': 'present'}}, 201);
    }
    if (path == '/field/attendance') {
      return json({'data': {'date': '2026-12-28', 'present': 0, 'absent': 1, 'rate': 0, 'people': [
        {'id': 21, 'name': 'Grace Achieng', 'job_title': 'Carpenter', 'status': null, 'clock_in': null, 'clock_out': null},
      ]}});
    }
    return json({'data': home});
  });

  static final home = {
    'user': {'name': 'Alex Okello', 'email': 'a@example.test', 'company': 'Build Co', 'job_title': 'Foreman'},
    'can': {for (final c in ['tasks', 'update_tasks', 'attendance', 'clock', 'reports', 'send_report', 'safety', 'report_safety', 'materials', 'request_material']) c: true},
    'weather': {'sunny': 'Sunny'},
    'projects': [
      {'id': 3, 'name': 'Northern Bypass', 'place': 'Kampala', 'code': 'NB', 'status': 'active', 'status_label': 'On track', 'late': false, 'progress': 64},
    ],
    'my_open_tasks': 5, 'attendance': {'present': 24}, 'unread': 1,
    'alerts': [{'kind': 'tasks', 'text': '2 of your tasks are overdue'}],
  };
}

void main() {
  late Directory folder;
  late _Server server;
  late _Memory vault;

  setUp(() async {
    folder = await Directory.systemTemp.createTemp('infrahub');
    Hive.init(folder.path);
    server = _Server();
    vault = _Memory();
  });
  tearDown(() async {
    await Hive.close();
    await folder.delete(recursive: true);
  });

  Future<Api> api({bool signedIn = true}) async {
    if (signedIn) vault.kept.addAll({'token': 't', 'user': '{"id":7,"name":"Alex"}'});
    final api = Api(client: server.client, vault: vault);
    await api.start();
    return api;
  }

  test('sign-in is kept, and a wrong password says so', () async {
    final a = await api(signedIn: false);
    await expectLater(a.signIn('a@b.c', 'wrong'), throwsA(predicate((e) => '$e' == 'Wrong email or password.')));
    await a.signIn('a@b.c', 'right');
    expect(a.signedIn, isTrue);
    expect(vault.kept['token'], 't');
  });

  test('without a connection a report is kept and later sent once, with the same key', () async {
    final a = await api();
    server.answer = 503;
    expect(await a.send('/field/reports', {'notes': 'x'}, label: 'Report', photos: [Uint8List.fromList([1, 2])]), isNull);
    server.down = true;
    await a.flush();
    expect(a.unsent.single.label, 'Report');
    server..down = false..answer = null;
    await Future.wait([a.flush(), a.flush()]);
    expect(a.unsent, isEmpty);
    expect(server.keys.length, 2);
    expect(server.keys.toSet().length, 1);
    expect(a.sent.value, 1);
  });

  test('kept work goes out as soon as anything loads again', () async {
    final a = await api();
    server.down = true;
    await a.send('/x', {}, label: 'X');
    server.down = false;
    await a.get('/field/home');
    await Future<void>.delayed(const Duration(milliseconds: 100));
    expect(a.unsent, isEmpty);
  });

  test('what the server refuses is reported, not kept trying', () async {
    final a = await api();
    server.answer = 422;
    await expectLater(a.send('/x', {}, label: 'X'), throwsA(isA<Refused>()));
    expect(a.unsent, isEmpty);

    server.down = true;
    await a.send('/x', {}, label: 'X');
    server.down = false;
    await a.flush();
    expect(a.unsent.single.error, 'Not accepted');
    await a.flush();
    expect(server.paths.length, 2);
    await a.discard(a.unsent.single);
    expect(a.unsent, isEmpty);
  });

  test('unsent work belongs to the person who made it', () async {
    final a = await api();
    server.down = true;
    await a.send('/x', {}, label: 'X');
    a.user = {'id': 8};
    expect(a.unsent, isEmpty);
    a.user = {'id': 7};
    expect(a.unsent, hasLength(1));
  });

  test('the last copy is shown without a connection, and goes at sign-out', () async {
    final a = await api();
    await a.get('/field/home');
    server.down = true;
    expect((await a.get('/field/home')).old, isTrue);
    await a.signOut();
    expect(a.signedIn, isFalse);
    expect(vault.kept, isEmpty);
    await expectLater(a.get('/field/home'), throwsA(isA<NoConnection>()));
  });

  testWidgets('someone checked in can be checked out straight away', (tester) async {
    tester.view..physicalSize = const Size(390, 844)..devicePixelRatio = 1;
    addTearDown(tester.view.reset);
    Future<void> settle() async {
      for (var i = 0; i < 6; i++) {
        await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 25)));
        await tester.pump(const Duration(milliseconds: 400));
      }
    }

    final a = (await tester.runAsync(() async {
      for (final box in ['copies', 'outbox', 'prefs']) {
        await Hive.openBox<dynamic>(box, bytes: Uint8List(0));
      }
      return api();
    }))!;
    await tester.pumpWidget(InfraHubApp(api: a));
    await settle();
    await tester.tap(find.text('Team'));
    await settle();
    await tester.tap(find.text('Check in'));
    await settle();
    expect(find.text('In 07:30'), findsOneWidget);
    await tester.tap(find.text('Check out'));
    await settle();
    expect(find.text('Out 16:00'), findsOneWidget);
    expect(tester.takeException(), isNull);
    await tester.pumpWidget(const SizedBox());
  });

  test('a moment in UTC shows as the day on the phone', () {
    final evening = DateTime(DateTime.now().year, 3, 9, 0, 30);
    expect(day(evening.toUtc().toIso8601String()), '9 Mar');
    expect(day('${DateTime.now().year}-03-09'), '9 Mar');
  });

  for (final (name, size, scale) in [('a small phone with large text', const Size(320, 640), 1.6), ('a normal phone', const Size(390, 844), 1.0), ('a tablet', const Size(1000, 800), 1.0)]) {
    testWidgets('the main screens fit $name', (tester) async {
      tester.view..physicalSize = size..devicePixelRatio = 1;
      tester.platformDispatcher.textScaleFactorTestValue = scale;
      addTearDown(tester.view.reset);
      addTearDown(tester.platformDispatcher.clearTextScaleFactorTestValue);

      Future<void> settle() async {
        for (var i = 0; i < 6; i++) {
          await tester.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 25)));
          await tester.pump(const Duration(milliseconds: 400));
        }
      }

      // In memory: the test clock never lets real file writes finish.
      final a = (await tester.runAsync(() async {
        for (final box in ['copies', 'outbox', 'prefs']) {
          await Hive.openBox<dynamic>(box, bytes: Uint8List(0));
        }
        return api();
      }))!;
      await tester.pumpWidget(InfraHubApp(api: a));
      await settle();
      expect(find.text('Northern Bypass'), findsOneWidget);
      expect(find.text('64%'), findsOneWidget);

      await tester.tap(find.text('Report'));
      await settle();
      expect(find.text('Daily Site Report'), findsOneWidget);
      await tester.tap(find.text('Me'));
      await settle();
      expect(find.text('Log out'), findsOneWidget);
      expect(tester.takeException(), isNull);
      await tester.pumpWidget(const SizedBox());
    });
  }
}
