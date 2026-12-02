import 'dart:io';

import 'package:app_links/app_links.dart';
import 'package:flutter/foundation.dart';
import 'package:shared_preferences/shared_preferences.dart';

import 'api.dart';
import 'apk_meta.dart';

/// App-wide state: the signed-in user, the language and the API client.
class AppState extends ChangeNotifier {
  // 10.0.2.2 is the Android emulator's alias for the computer running `php artisan serve`.
  static const defaultBaseUrl = 'http://10.0.2.2:8000/api/v1';

  late final ApiClient api = ApiClient(baseUrl: defaultBaseUrl, onUnauthorized: _expired);
  SharedPreferences? _prefs;
  Map<String, dynamic>? user;
  String lang = 'bn';
  bool ready = false;

  /// Where the server address came from: 'manual' (typed / opened from a link), 'website' (written into the
  /// APK when it was downloaded) or 'default'.
  String serverSource = 'default';

  bool get signedIn => api.token != null && user != null;
  String get baseUrl => api.baseUrl;
  int get userId => (user?['id'] as num?)?.toInt() ?? 0;

  Future<void> init() async {
    _prefs = await SharedPreferences.getInstance();
    lang = _prefs!.getString('lang') ?? 'bn';
    await _chooseServer();
    _listenForLinks();
    api.token = _prefs!.getString('token');
    if (api.token != null) {
      try {
        final r = await api.get('/me');
        user = Map<String, dynamic>.from(r['user'] as Map);
        lang = (user!['locale'] as String?) ?? lang;
      } on ApiException catch (e) {
        // An expired token is cleared by the 401 handler; a network error keeps the session for later.
        if (e.status == 401) api.token = null;
      }
    }
    ready = true;
    notifyListeners();
  }

  void _expired() {
    api.token = null;
    user = null;
    _prefs?.remove('token');
    notifyListeners();
  }

  Future<void> _accept(dynamic r) async {
    api.token = r['token'] as String;
    user = Map<String, dynamic>.from(r['user'] as Map);
    await _prefs?.setString('token', api.token!);
    notifyListeners();
  }

  bool get isOwnerAccount => user?['role'] == 'owner';

  /// Signs in. Returns null when signed in, or the code challenge (`phone`, `resend_in`, maybe `dev_code`)
  /// when the phone number still has to be confirmed.
  Future<Map<String, dynamic>?> login(String phone, String password) async {
    final r = await api.post('/auth/login', {'phone': phone, 'password': password});
    if (r['needs_verification'] == true) return Map<String, dynamic>.from(r as Map);
    await _accept(r);
    return null;
  }

  /// Creates the account and returns the code challenge. [role] is `investor` or `owner`.
  Future<Map<String, dynamic>> register(String name, String phone, String password, {String role = 'investor'}) async {
    final r = await api.post('/auth/register', {'name': name, 'phone': phone, 'password': password, 'role': role, 'locale': lang});
    return Map<String, dynamic>.from(r as Map);
  }

  /// Confirms the code and signs in.
  Future<void> verifyOtp(String phone, String code) async => _accept(await api.post('/auth/otp/verify', {'phone': phone, 'code': code}));

  Future<Map<String, dynamic>> resendOtp(String phone, String purpose) async =>
      Map<String, dynamic>.from(await api.post('/auth/otp/resend', {'phone': phone, 'purpose': purpose}) as Map);

  Future<Map<String, dynamic>> forgotPassword(String phone) async =>
      Map<String, dynamic>.from(await api.post('/auth/password/forgot', {'phone': phone}) as Map);

  Future<void> resetPassword(String phone, String code, String password) async =>
      api.post('/auth/password/reset', {'phone': phone, 'code': code, 'password': password});

  Future<void> logout() async {
    try {
      await api.post('/auth/logout');
    } catch (_) {}
    _expired();
  }

  Future<void> setLang(String code) async {
    lang = code;
    await _prefs?.setString('lang', code);
    notifyListeners();
    if (signedIn) {
      try {
        await api.put('/me', {'locale': code});
      } catch (_) {}
    }
  }

  /// Saved by hand > address the website wrote into this APK > built-in default.
  Future<void> _chooseServer() async {
    final saved = _prefs!.getString('baseUrl');
    if (saved != null && saved.isNotEmpty) {
      api.baseUrl = saved;
      serverSource = 'manual';
      return;
    }
    final meta = await readInstalledApkMeta();
    final injected = meta?['api'];
    if (injected is String && Uri.tryParse(injected)?.hasScheme == true) {
      api.baseUrl = _clean(injected);
      serverSource = 'website';
      return;
    }
    api.baseUrl = defaultBaseUrl;
    serverSource = 'default';
  }

  String _clean(String url) {
    var u = url.trim();
    while (u.endsWith('/')) {
      u = u.substring(0, u.length - 1);
    }
    return u;
  }

  /// Opening  investorapp://connect?api=https://example.com/api/v1  on the phone sets the server.
  void _listenForLinks() {
    if (!(Platform.isAndroid || Platform.isIOS)) return;
    try {
      final links = AppLinks();
      links.getInitialLink().then(_handleLink);
      links.uriLinkStream.listen(_handleLink);
    } catch (_) {}
  }

  void _handleLink(Uri? uri) {
    if (uri == null || uri.scheme != 'investorapp' || uri.host != 'connect') return;
    final api = uri.queryParameters['api'];
    if (api != null && Uri.tryParse(api)?.hasScheme == true) {
      setBaseUrl(api);
    }
  }

  Future<void> setBaseUrl(String url) async {
    api.baseUrl = _clean(url);
    serverSource = 'manual';
    await _prefs?.setString('baseUrl', api.baseUrl);
    notifyListeners();
  }

  /// Forget a manually typed address and go back to the one that came with the download.
  Future<void> resetServer() async {
    await _prefs?.remove('baseUrl');
    await _chooseServer();
    notifyListeners();
  }

  /// True when the server answers at the configured address.
  Future<bool> pingServer() async {
    try {
      final r = await api.get('/ping');
      return r is Map && r['status'] == 'ok';
    } catch (_) {
      return false;
    }
  }
}
