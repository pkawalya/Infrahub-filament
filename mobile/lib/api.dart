import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:hive_ce_flutter/hive_flutter.dart';
import 'package:http/http.dart' as http;

typedef Json = Map<String, dynamic>;

/// Where InfraHub runs. For the test site: --dart-define=API=https://test.infrahub.click
const server = String.fromEnvironment('API', defaultValue: 'https://infrahub.click');

/// The server answered, and the answer was no.
class Refused implements Exception {
  Refused(this.message, this.status);
  final String message;
  final int status;

  /// Worth sending again later; anything else would be refused again.
  bool get temporary => status >= 500 || status == 429 || status == 401;

  @override
  String toString() => message;
}

class NoConnection implements Exception {
  @override
  String toString() => 'No connection. Try again when you are online.';
}

/// What a screen shows, and whether it is the copy from last time.
class Loaded {
  Loaded(this.body, {this.old = false});
  final Json body;
  final bool old;
  dynamic get data => body['data'];
}

/// Where the sign-in is kept: the phone's own safe storage.
abstract class Vault {
  Future<String?> read(String key);
  Future<void> write(String key, String? value);
}

class SecureVault implements Vault {
  static const _store = FlutterSecureStorage();
  @override
  Future<String?> read(String key) => _store.read(key: key);
  @override
  Future<void> write(String key, String? value) => value == null ? _store.delete(key: key) : _store.write(key: key, value: value);
}

/// Something made on this phone that the server does not have yet.
class Unsent {
  Unsent(this.key, this.value);
  final String key;
  final Map value;
  String get label => value['label'] as String;
  String? get error => value['error'] as String?;
}

/// Talks to /api/v1, keeps a copy of what was read, and holds what could not be sent.
class Api extends ChangeNotifier {
  Api({http.Client? client, Vault? vault, this.timeout = const Duration(seconds: 20)}) : _http = client ?? http.Client(), _vault = vault ?? SecureVault();

  final http.Client _http;
  final Vault _vault;
  final Duration timeout;

  String? _token;
  Json? user;
  late Box _copies;
  late Box _outbox;
  late Box _prefs;
  bool _flushing = false;

  bool get signedIn => _token != null;

  /// Goes up when kept work reached the server, so open screens load again.
  final sent = ValueNotifier<int>(0);

  Future<void> start() async {
    _copies = await Hive.openBox('copies');
    _outbox = await Hive.openBox('outbox');
    _prefs = await Hive.openBox('prefs');
    try {
      _token = await _vault.read('token');
      final saved = await _vault.read('user');
      user = saved == null ? null : jsonDecode(saved) as Json;
    } catch (_) {
      _token = null; // the phone's keys changed (for example after a restore): sign in again
    }
    if (user == null) _token = null;
  }

  dynamic pref(String key) => _prefs.get('${user?['id']}:$key');
  Future<void> setPref(String key, dynamic value) => value == null ? _prefs.delete('${user?['id']}:$key') : _prefs.put('${user?['id']}:$key', value);

  // ── Sign in ──────────────────────────────────────────────

  Future<void> signIn(String email, String password) async {
    final Json body;
    try {
      body = await _call('POST', '/auth/login', fields: {'email': email.trim(), 'password': password, 'device_name': 'InfraHub app'});
    } on Refused catch (e) {
      throw e.status == 422 ? Refused('Wrong email or password.', 422) : e;
    }
    _token = body['data']['token'] as String;
    user = body['data']['user'] as Json;
    await _vault.write('token', _token);
    await _vault.write('user', jsonEncode(user));
    notifyListeners();
    unawaited(flush());
  }

  /// Unsent work stays on the phone, tied to the person who made it.
  Future<void> signOut() async {
    if (_token != null) {
      try {
        await _call('POST', '/auth/logout').timeout(const Duration(seconds: 4));
      } catch (_) {/* the sign-in ends on this phone either way */}
    }
    await _forget();
  }

  Future<void> _forget() async {
    _token = null;
    user = null;
    await _vault.write('token', null);
    await _vault.write('user', null);
    await _copies.clear();
    notifyListeners();
  }

  // ── Reading ──────────────────────────────────────────────

  Future<Loaded> get(String path, [Map<String, String> query = const {}]) async {
    final full = query.isEmpty ? path : '$path?${Uri(queryParameters: query).query}';
    try {
      final body = await _call('GET', full);
      await _copies.put(full, jsonEncode(body));
      // The connection is back: send what was kept, without waiting for the timer.
      if (unsent.any((i) => i.error == null)) unawaited(flush());
      return Loaded(body);
    } on NoConnection {
      final copy = _copies.get(full) as String?;
      if (copy == null) rethrow;
      return Loaded(jsonDecode(copy) as Json, old: true);
    }
  }

  Future<void> markNotificationsRead() => _call('POST', '/field/notifications/read');

  // ── Sending ──────────────────────────────────────────────

  /// This person's kept work, oldest first; not what is on its way right now.
  List<Unsent> get unsent {
    final mine = _outbox.toMap().entries.where((e) => (e.value as Map)['user'] == user?['id'] && !_sending.contains(e.key)).map((e) => Unsent(e.key as String, e.value as Map)).toList();
    return mine..sort((a, b) => (a.value['at'] as int).compareTo(b.value['at'] as int));
  }

  /// Sends now and returns the answer, or keeps it on the phone and returns null.
  /// Throws [Refused] when the server does not accept it.
  Future<Json?> send(String path, Map<String, Object?> fields, {required String label, List<Uint8List> photos = const []}) async {
    final item = {
      'user': user?['id'], 'at': DateTime.now().millisecondsSinceEpoch, 'path': path, 'label': label, 'photos': photos,
      'fields': {for (final f in fields.entries) if (f.value != null && '${f.value}'.isNotEmpty) f.key: '${f.value}'},
    };
    final key = _newKey();
    // Kept first: if the app is closed while sending, nothing is lost.
    await _outbox.put(key, item);
    try {
      final body = await _post(key, item);
      await _outbox.delete(key);
      return body;
    } on Refused catch (e) {
      if (!e.temporary) {
        await _outbox.delete(key);
        rethrow;
      }
    } on NoConnection {/* kept */}
    notifyListeners();
    return null;
  }

  Future<void> flush() async {
    if (_flushing || !signedIn) return;
    _flushing = true;
    var count = 0;
    try {
      for (final item in unsent.where((i) => i.error == null)) {
        try {
          await _post(item.key, item.value);
          await _outbox.delete(item.key);
          count++;
        } on Refused catch (e) {
          if (e.temporary) break;
          await _outbox.put(item.key, {...item.value, 'error': e.message});
        } on NoConnection {
          break;
        }
      }
    } finally {
      _flushing = false;
    }
    if (count > 0) sent.value++;
    notifyListeners();
  }

  Future<void> retry(Unsent item) async {
    await _outbox.put(item.key, {...item.value}..remove('error'));
    notifyListeners();
    await flush();
  }

  Future<void> discard(Unsent item) async {
    await _outbox.delete(item.key);
    notifyListeners();
  }

  final _sending = <String>{};

  Future<Json> _post(String key, Map item) async {
    _sending.add(key);
    try {
      return await _call('POST', item['path'] as String, fields: (item['fields'] as Map).cast(), photos: (item['photos'] as List).cast(), key: key);
    } finally {
      _sending.remove(key);
    }
  }

  static String _newKey() {
    final random = Random.secure();
    return List.generate(16, (_) => random.nextInt(256).toRadixString(16).padLeft(2, '0')).join();
  }

  // ── The request itself ───────────────────────────────────

  Future<Json> _call(String method, String path, {Map<String, String> fields = const {}, List<Uint8List> photos = const [], String? key}) async {
    final request = http.MultipartRequest(method, Uri.parse('$server/api/v1$path'));
    final http.BaseRequest toSend;
    final headers = {'Accept': 'application/json', if (_token != null) 'Authorization': 'Bearer $_token', 'X-Idempotency-Key': ?key};
    if (method == 'GET') {
      toSend = http.Request('GET', request.url)..headers.addAll(headers);
    } else {
      request
        ..headers.addAll(headers)
        ..fields.addAll(fields)
        ..files.addAll([for (final (i, p) in photos.indexed) http.MultipartFile.fromBytes('photos[]', p, filename: 'photo-${i + 1}.jpg')]);
      toSend = request;
    }

    final int status;
    final String text;
    try {
      // Photos over a slow connection take longer than a plain request.
      final response = await _http.send(toSend).timeout(timeout * (1 + photos.length));
      status = response.statusCode;
      text = await response.stream.bytesToString().timeout(timeout);
    } catch (_) {
      throw NoConnection();
    }

    Json body;
    try {
      body = jsonDecode(text) as Json;
    } catch (_) {
      if (status < 300) throw NoConnection(); // a Wi-Fi login page, not InfraHub
      body = {};
    }
    if (status < 300) return body;
    if (status == 401 && _token != null) {
      await _forget();
      throw Refused('Please sign in again.', 401);
    }
    final errors = body['errors'];
    final first = errors is Map && errors.isNotEmpty ? (errors.values.first as List).first as String : null;
    throw Refused(first ?? (status == 404 ? 'Not found, or not open to you.' : body['message'] as String? ?? 'The server had a problem. Try again.'), status);
  }
}
