import 'dart:async';
import 'dart:convert';

import 'package:http/http.dart' as http;

class ApiException implements Exception {
  final String message;
  final int? statusCode;
  ApiException(this.message, {this.statusCode});
  @override
  String toString() => message;
}

class Business {
  final int id;
  final String name;
  final bool isDemo;
  Business.fromJson(Map<String, dynamic> json)
    : id = json['id'] as int,
      name = json['name'] as String,
      isDemo = json['is_demo'] as bool;
}

class Product {
  final int id;
  final String name;
  final int sackGrams;
  final int priceCentavos;
  final int availableGrams;
  Product.fromJson(Map<String, dynamic> json)
    : id = json['id'] as int,
      name = json['name'] as String,
      sackGrams = json['sack_grams'] as int,
      priceCentavos = json['price_centavos'] as int,
      availableGrams = json['available_grams'] as int;
}

class RiceFlowApi {
  final http.Client client;
  final String baseUrl;
  final Duration requestTimeout;
  String? _token;
  RiceFlowApi({
    http.Client? client,
    String? baseUrl,
    this.requestTimeout = const Duration(seconds: 15),
  }) : client = client ?? http.Client(),
       baseUrl =
           baseUrl ??
           const String.fromEnvironment(
             'API_BASE_URL',
             defaultValue: 'http://10.0.2.2:8000/api/v1',
           );
  Future<Map<String, dynamic>> _request(
    String method,
    String path, [
    Map<String, dynamic>? body,
  ]) async {
    final abortTrigger = Completer<void>();
    late final Uri uri;
    try {
      uri = Uri.parse('$baseUrl$path');
    } on FormatException {
      throw ApiException('The API server address is invalid.');
    }
    final request = http.AbortableRequest(
      method,
      uri,
      abortTrigger: abortTrigger.future,
    );
    final requestToken = _token;
    request.headers.addAll({
      'Accept': 'application/json',
      'Content-Type': 'application/json',
      if (requestToken != null) 'Authorization': 'Bearer $requestToken',
    });
    if (body != null) request.body = jsonEncode(body);
    late final http.Response response;
    try {
      response =
          await (() async {
            final streamed = await client.send(request);
            return http.Response.fromStream(streamed);
          })().timeout(
            requestTimeout,
            onTimeout: () {
              if (!abortTrigger.isCompleted) abortTrigger.complete();
              throw TimeoutException('The server took too long to respond.');
            },
          );
    } on TimeoutException {
      if (!abortTrigger.isCompleted) abortTrigger.complete();
      throw ApiException('The server took too long to respond. Try again.');
    } on http.RequestAbortedException {
      throw ApiException('The server took too long to respond. Try again.');
    } on http.ClientException {
      throw ApiException(
        'Could not connect to the server. Check your connection and try again.',
      );
    }
    if (response.statusCode == 204) return {};
    if (response.statusCode == 401 || response.statusCode == 403) {
      if (_token == requestToken) _token = null;
      throw ApiException(
        response.statusCode == 401
            ? 'Your session has expired. Sign in again.'
            : 'This inventory is unavailable for your account.',
        statusCode: response.statusCode,
      );
    }
    Map<String, dynamic> data;
    try {
      data = jsonDecode(response.body) as Map<String, dynamic>;
    } catch (_) {
      throw ApiException('The server returned an unreadable response.');
    }
    if (response.statusCode >= 400) {
      if (response.statusCode >= 500) {
        const statusMessage =
            'The service is temporarily unavailable. Try again.';
        throw ApiException(statusMessage, statusCode: response.statusCode);
      }
      final errors = data['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          throw ApiException(
            first.first.toString(),
            statusCode: response.statusCode,
          );
        }
      }
      throw ApiException(
        'Request failed. Check your details and try again.',
        statusCode: response.statusCode,
      );
    }
    return data;
  }

  Future<void> login(String email, String password) async {
    final data = await _request('POST', '/login', {
      'email': email,
      'password': password,
      'device_name': 'RiceFlow Flutter',
    });
    _token = data['token'] as String;
  }

  Future<List<Business>> businesses() async =>
      (await _allPages('/businesses')).map(Business.fromJson).toList();
  Future<List<Product>> products(int business) async =>
      (await _allPages('/businesses/$business/products'))
          .map(Product.fromJson)
          .toList();
  Future<List<Map<String, dynamic>>> _allPages(String path) async {
    final rows = <Map<String, dynamic>>[];
    var page = 1;
    while (true) {
      final data = await _request('GET', '$path?page=$page');
      rows.addAll((data['data'] as List).cast<Map<String, dynamic>>());
      if (page >= (data['last_page'] as int)) break;
      page++;
    }
    return rows;
  }

  Future<void> logout() async {
    final token = _token;
    try {
      await _request('POST', '/logout');
    } finally {
      if (_token == token) _token = null;
    }
  }

  void close() => client.close();
}
