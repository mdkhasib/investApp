import 'package:dio/dio.dart';

/// An error from the server, with a message that is safe to show the user.
class ApiException implements Exception {
  ApiException(this.message, {this.status});
  final String message;
  final int? status;

  @override
  String toString() => message;
}

/// Thin wrapper around Dio for the Laravel API (JSON, Bearer token).
class ApiClient {
  ApiClient({required this.baseUrl, this.token, this.onUnauthorized}) {
    _dio = Dio(BaseOptions(
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ));
  }

  String baseUrl;
  String? token;
  void Function()? onUnauthorized;
  late final Dio _dio;

  Options get _opts => Options(headers: {if (token != null) 'Authorization': 'Bearer $token'});

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) => _run(() => _dio.get('$baseUrl$path', queryParameters: _clean(query), options: _opts));

  Future<dynamic> post(String path, [Object? body]) => _run(() => _dio.post('$baseUrl$path', data: body ?? {}, options: _opts));

  Future<dynamic> put(String path, [Object? body]) => _run(() => _dio.put('$baseUrl$path', data: body ?? {}, options: _opts));

  Future<dynamic> delete(String path) => _run(() => _dio.delete('$baseUrl$path', options: _opts));

  /// Multipart upload. [files] maps a field name (use `evidence[]` for several) to local paths.
  Future<dynamic> upload(String path, {Map<String, dynamic> fields = const {}, Map<String, List<String>> files = const {}}) async {
    final form = FormData();
    fields.forEach((k, v) {
      if (v != null) form.fields.add(MapEntry(k, v.toString()));
    });
    for (final e in files.entries) {
      for (final p in e.value) {
        form.files.add(MapEntry(e.key, await MultipartFile.fromFile(p)));
      }
    }
    return _run(() => _dio.post('$baseUrl$path', data: form, options: _opts));
  }

  Map<String, dynamic>? _clean(Map<String, dynamic>? q) {
    if (q == null) return null;
    return Map.fromEntries(q.entries.where((e) => e.value != null && e.value.toString().isNotEmpty));
  }

  Future<dynamic> _run(Future<Response<dynamic>> Function() call) async {
    try {
      final r = await call();
      return r.data;
    } on DioException catch (e) {
      final status = e.response?.statusCode;
      if (status == 401) onUnauthorized?.call();
      final data = e.response?.data;
      if (data is Map) {
        final errors = data['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final first = errors.values.first;
          throw ApiException(first is List ? first.first.toString() : first.toString(), status: status);
        }
        if (data['message'] != null) throw ApiException(data['message'].toString(), status: status);
      }
      if (e.type == DioExceptionType.connectionError || e.type == DioExceptionType.connectionTimeout) {
        throw ApiException('Cannot reach the server. Check your internet connection and the server address in Profile > Server.');
      }
      throw ApiException('Something went wrong (${status ?? 'network'}).', status: status);
    }
  }
}
