import 'dart:convert';

import 'package:flutter/services.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

import 'config.dart';

class ApiException implements Exception {
  ApiException(this.status, this.message, [this.errors = const {}]);
  final int status;
  final String message;
  final Map<String, List<String>> errors;
  @override
  String toString() => message;
}

/// Thin JSON client for the Laravel API. The bearer token lives in the platform keystore
/// (Android Keystore-backed EncryptedSharedPreferences), never in plain preferences.
class Api {
  Api({http.Client? client, FlutterSecureStorage? storage})
      : _http = client ?? http.Client(),
        _storage = storage ?? const FlutterSecureStorage();

  final http.Client _http;
  final FlutterSecureStorage _storage;
  static const _tokenKey = 'rm_token';
  String? _token;
  void Function()? onUnauthorized;

  String? _deviceId;

  Future<void> load() async {
    _token = await _storage.read(key: _tokenKey);
    try {
      // Same phone = same ID even after a SIM change; free listings are counted per phone.
      _deviceId = await const MethodChannel('rentmyghar/device').invokeMethod<String>('androidId');
    } catch (_) {
      _deviceId = null; // not Android / tests
    }
  }
  bool get hasToken => _token != null;

  /// Small saved settings (e.g. the app language), kept with the token in the keystore.
  Future<String?> pref(String key) => _storage.read(key: key);
  Future<void> setPref(String key, String? v) => v == null ? _storage.delete(key: key) : _storage.write(key: key, value: v);
  Future<void> setToken(String? t) async {
    _token = t;
    t == null ? await _storage.delete(key: _tokenKey) : await _storage.write(key: _tokenKey, value: t);
  }

  Uri uri(String path, [Map<String, dynamic>? query]) {
    final qp = <String, List<String>>{};
    query?.forEach((k, v) {
      if (v == null || v == '') return;
      if (v is List) {
        if (v.isNotEmpty) qp['$k[]'] = v.map((e) => '$e').toList();
      } else {
        qp[k] = ['$v'];
      }
    });
    final base = Uri.parse('${AppConfig.apiBaseUrl}/api/v1/${path.replaceFirst(RegExp(r'^/'), '')}');
    return qp.isEmpty ? base : base.replace(queryParameters: qp);
  }

  Map<String, String> get _headers => {
        'Accept': 'application/json',
        if (_token != null) 'Authorization': 'Bearer $_token',
        if (_deviceId != null && _deviceId!.isNotEmpty) 'X-Device-Id': _deviceId!,
      };

  Future<dynamic> get(String path, [Map<String, dynamic>? query]) => _send(_http.get(uri(path, query), headers: _headers));
  Future<dynamic> post(String path, [Object? body]) => _json('POST', path, body);
  Future<dynamic> patch(String path, [Object? body]) => _json('PATCH', path, body);
  Future<dynamic> put(String path, [Object? body]) => _json('PUT', path, body);
  Future<dynamic> delete(String path, [Object? body]) => _json('DELETE', path, body);

  Future<dynamic> _json(String method, String path, Object? body) {
    final req = http.Request(method, uri(path))
      ..headers.addAll({..._headers, 'Content-Type': 'application/json'})
      ..body = jsonEncode(body ?? {});
    return _send(_http.send(req).then(http.Response.fromStream));
  }

  /// Multipart upload (photos). [fields] are sent as form fields.
  Future<dynamic> upload(String path, {required String field, required Uint8List bytes, required String filename, Map<String, String> fields = const {}}) {
    final req = http.MultipartRequest('POST', uri(path))
      ..headers.addAll(_headers)
      ..fields.addAll(fields)
      ..files.add(http.MultipartFile.fromBytes(field, bytes, filename: filename));
    return _send(_http.send(req).then(http.Response.fromStream));
  }

  Future<dynamic> _send(Future<http.Response> f) async {
    late http.Response res;
    try {
      res = await f.timeout(const Duration(seconds: 30));
    } catch (_) {
      throw ApiException(0, 'No internet connection. Please try again.');
    }
    dynamic data;
    try {
      data = res.body.isEmpty ? null : jsonDecode(utf8.decode(res.bodyBytes));
    } catch (_) {
      data = null;
    }
    if (res.statusCode >= 200 && res.statusCode < 300) return data;
    if (res.statusCode == 401 && _token != null) {
      await setToken(null);
      onUnauthorized?.call();
    }
    final errors = <String, List<String>>{};
    if (data is Map && data['errors'] is Map) {
      (data['errors'] as Map).forEach((k, v) => errors['$k'] = (v as List).map((e) => '$e').toList());
    }
    final msg = errors.isNotEmpty ? errors.values.first.first : (data is Map && data['message'] is String ? data['message'] as String : 'Something went wrong (${res.statusCode}).');
    throw ApiException(res.statusCode, msg, errors);
  }
}
