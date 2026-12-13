import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

class ProfitLensApiException implements Exception {
  const ProfitLensApiException(this.message, this.statusCode, {this.code});

  final String message;
  final int statusCode;
  final String? code;

  @override
  String toString() => message;
}

abstract class ProfitLensSessionStore {
  Future<String?> read({required String key});
  Future<void> write({required String key, required String value});
  Future<void> delete({required String key});
}

class _SecureProfitLensSessionStore implements ProfitLensSessionStore {
  _SecureProfitLensSessionStore(this.storage);

  final FlutterSecureStorage storage;

  @override
  Future<String?> read({required String key}) => storage.read(key: key);

  @override
  Future<void> write({required String key, required String value}) =>
      storage.write(key: key, value: value);

  @override
  Future<void> delete({required String key}) => storage.delete(key: key);
}

class ProfitLensApiClient {
  ProfitLensApiClient({
    String? baseUrl,
    http.Client? httpClient,
    ProfitLensSessionStore? sessionStore,
  })  : baseUrl = (baseUrl ??
                const String.fromEnvironment(
                  'API_BASE_URL',
                  defaultValue: 'http://10.0.2.2:8000/api/v1',
                ))
            .replaceFirst(RegExp(r'/$'), ''),
        _http = httpClient ?? http.Client(),
        _storage = sessionStore ?? _SecureProfitLensSessionStore(const FlutterSecureStorage());

  final String baseUrl;
  final http.Client _http;
  final ProfitLensSessionStore _storage;

  static const _tokenKey = 'profitlens_access_token';
  static const _expiresAtKey = 'profitlens_access_token_expires_at';
  static const _workspaceKey = 'profitlens_active_workspace';

  Future<Map<String, dynamic>> _request(
    String path, {
    String method = 'GET',
    Map<String, dynamic>? body,
    bool workspace = false,
  }) async {
    final token = await _storage.read(key: _tokenKey);
    final expiryText = await _storage.read(key: _expiresAtKey);
    if (token != null) {
      final expiry = expiryText == null ? null : DateTime.tryParse(expiryText)?.toUtc();
      if (expiry == null || !expiry.isAfter(DateTime.now().toUtc())) {
        await clearSession();
        throw const ProfitLensApiException(
          'Your session has expired. Please sign in again.',
          401,
          code: 'SESSION_EXPIRED',
        );
      }
    }
    final workspaceId = workspace ? await _storage.read(key: _workspaceKey) : null;
    final headers = <String, String>{'Accept': 'application/json'};
    if (body != null) headers['Content-Type'] = 'application/json';
    if (token != null) headers['Authorization'] = 'Bearer $token';
    if (workspaceId != null) headers['X-Workspace-ID'] = workspaceId;

    final uri = Uri.parse('$baseUrl$path');
    late final http.Response response;
    try {
      if (method == 'POST') {
        response = await _http
            .post(uri, headers: headers, body: body == null ? null : jsonEncode(body))
            .timeout(const Duration(seconds: 15));
      } else if (method == 'PUT') {
        response = await _http
            .put(uri, headers: headers, body: body == null ? null : jsonEncode(body))
            .timeout(const Duration(seconds: 15));
      } else if (method == 'DELETE') {
        response = await _http.delete(uri, headers: headers).timeout(const Duration(seconds: 15));
      } else {
        response = await _http.get(uri, headers: headers).timeout(const Duration(seconds: 15));
      }
    } on TimeoutException {
      throw const ProfitLensApiException(
        'The API request timed out. Check your connection and retry.',
        0,
        code: 'REQUEST_TIMEOUT',
      );
    } on SocketException {
      throw const ProfitLensApiException(
        'The API is unreachable. Check your connection and retry.',
        0,
        code: 'NETWORK_UNAVAILABLE',
      );
    } catch (_) {
      throw const ProfitLensApiException(
        'The API request could not be completed.',
        0,
        code: 'NETWORK_ERROR',
      );
    }

    Map<String, dynamic> decoded = {};
    if (response.body.isNotEmpty) {
      try {
        final parsed = jsonDecode(response.body);
        if (parsed is Map<String, dynamic>) {
          decoded = parsed;
        } else {
          throw const FormatException('Expected JSON object.');
        }
      } on FormatException {
        throw ProfitLensApiException(
          'The API returned an invalid response.',
          response.statusCode,
          code: 'INVALID_RESPONSE',
        );
      }
    }

    if (response.statusCode == 401) {
      await clearSession();
    }
    if (response.statusCode < 200 || response.statusCode >= 300) {
      final error = decoded['error'];
      throw ProfitLensApiException(
        error is Map<String, dynamic>
            ? (error['message'] as String? ?? 'The API request failed.')
            : 'The API request failed.',
        response.statusCode,
        code: error is Map<String, dynamic> ? error['code'] as String? : null,
      );
    }
    return decoded;
  }

  Future<void> register({
    required String email,
    required String displayName,
    required String password,
  }) async {
    await _request('/auth/register', method: 'POST', body: {
      'email': email,
      'display_name': displayName,
      'password': password,
    });
  }

  Future<Map<String, dynamic>> login({
    required String email,
    required String password,
    String deviceName = 'ProfitLens Android',
  }) async {
    final response = await _request('/auth/login', method: 'POST', body: {
      'email': email,
      'password': password,
      'device_name': deviceName,
    });
    final data = response['data'] as Map<String, dynamic>;
    final token = data['token'] as String;
    final expiresAt = data['expires_at'] as String?;
    if (expiresAt == null || DateTime.tryParse(expiresAt) == null) {
      throw const ProfitLensApiException('The API returned an invalid session expiry.', 0, code: 'INVALID_RESPONSE');
    }
    await _storage.write(key: _tokenKey, value: token);
    await _storage.write(key: _expiresAtKey, value: expiresAt);
    return data['user'] as Map<String, dynamic>;
  }

  Future<void> logout() async {
    try {
      await _request('/auth/logout', method: 'POST');
    } finally {
      await clearSession();
    }
  }

  Future<void> clearSession() async {
    await _storage.delete(key: _tokenKey);
    await _storage.delete(key: _expiresAtKey);
    await _storage.delete(key: _workspaceKey);
  }

  Future<Map<String, dynamic>> currentUser() async {
    final response = await _request('/me');
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> workspaces() async {
    final response = await _request('/workspaces');
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> createWorkspace({
    required String name,
    required String baseCurrency,
  }) async {
    final response = await _request('/workspaces', method: 'POST', body: {
      'name': name,
      'base_currency': baseCurrency,
    });
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> sessions() async {
    final response = await _request('/auth/sessions');
    return response['data'] as List<dynamic>;
  }

  Future<bool> revokeSession(String sessionId) async {
    final response = await _request(
      '/auth/sessions/${Uri.encodeComponent(sessionId)}',
      method: 'DELETE',
    );
    final data = response['data'] as Map<String, dynamic>;
    return data['revoked'] as bool;
  }

  Future<void> selectWorkspace(String workspaceId) async {
    await _storage.write(key: _workspaceKey, value: workspaceId);
  }

  Future<List<dynamic>> businesses() async {
    final response = await _request('/workspace/businesses', workspace: true);
    return response['data'] as List<dynamic>;
  }


  Future<Map<String, dynamic>> createBusiness({
    required String businessCode,
    required String legalName,
    required String timezoneName,
  }) async {
    final response = await _request('/workspace/businesses', method: 'POST', workspace: true, body: {
      'business_code': businessCode,
      'legal_name': legalName,
      'timezone_name': timezoneName,
    });
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> uploadWorkspaceFile(
    File file, {
    String? businessId,
  }) async {
    final token = await _storage.read(key: _tokenKey);
    final expiryText = await _storage.read(key: _expiresAtKey);
    if (token != null) {
      final expiry = expiryText == null ? null : DateTime.tryParse(expiryText)?.toUtc();
      if (expiry == null || !expiry.isAfter(DateTime.now().toUtc())) {
        await clearSession();
        throw const ProfitLensApiException(
          'Your session has expired. Please sign in again.',
          401,
          code: 'SESSION_EXPIRED',
        );
      }
    }
    final workspaceId = await _storage.read(key: _workspaceKey);
    if (workspaceId == null || workspaceId.isEmpty) {
      throw const ProfitLensApiException(
        'Select a workspace before uploading a file.',
        400,
        code: 'WORKSPACE_REQUIRED',
      );
    }

    final request = http.MultipartRequest('POST', Uri.parse('$baseUrl/workspace/files'));
    request.headers['Accept'] = 'application/json';
    request.headers['X-Workspace-ID'] = workspaceId;
    if (token != null) request.headers['Authorization'] = 'Bearer $token';
    if (businessId != null && businessId.isNotEmpty) request.fields['business_id'] = businessId;
    request.files.add(await http.MultipartFile.fromPath('file', file.path));

    late final http.Response response;
    try {
      final streamed = await _http.send(request).timeout(const Duration(seconds: 60));
      response = await http.Response.fromStream(streamed);
    } on TimeoutException {
      throw const ProfitLensApiException(
        'The upload timed out. Check your connection and retry.',
        0,
        code: 'REQUEST_TIMEOUT',
      );
    } on SocketException {
      throw const ProfitLensApiException(
        'The upload could not reach the API. Check your connection and retry.',
        0,
        code: 'NETWORK_UNAVAILABLE',
      );
    } catch (_) {
      throw const ProfitLensApiException(
        'The upload could not be completed.',
        0,
        code: 'UPLOAD_FAILED',
      );
    }

    Map<String, dynamic> decoded = {};
    if (response.body.isNotEmpty) {
      try {
        final parsed = jsonDecode(response.body);
        if (parsed is Map<String, dynamic>) {
          decoded = parsed;
        } else {
          throw const FormatException('Expected JSON object.');
        }
      } on FormatException {
        throw ProfitLensApiException(
          'The API returned an invalid upload response.',
          response.statusCode,
          code: 'INVALID_RESPONSE',
        );
      }
    }
    if (response.statusCode == 401) await clearSession();
    if (response.statusCode < 200 || response.statusCode >= 300) {
      final error = decoded['error'];
      throw ProfitLensApiException(
        error is Map<String, dynamic>
            ? (error['message'] as String? ?? 'The file could not be uploaded.')
            : 'The file could not be uploaded.',
        response.statusCode,
        code: error is Map<String, dynamic> ? error['code'] as String? : null,
      );
    }
    return decoded['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> files() async {
    final response = await _request('/workspace/files', workspace: true);
    return response['data'] as List<dynamic>;
  }

  Future<List<dynamic>> units() async {
    final response = await _request('/workspace/units', workspace: true);
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> createUnit({required String code, required String displayName, required String dimensionKey}) async {
    final response = await _request(
      '/workspace/units',
      method: 'POST',
      workspace: true,
      body: {'unit_code': code, 'display_name': displayName, 'dimension_key': dimensionKey},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> products(String businessId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products',
      workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> createProduct(
    String businessId, {
    String? sku,
    required String name,
    required String baseUnitId,
  }) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products',
      method: 'POST',
      workspace: true,
      body: {'sku': sku, 'name': name, 'base_unit_id': baseUnitId},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> createProductAlias(String businessId, String productId, String alias) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products/${Uri.encodeComponent(productId)}/aliases',
      method: 'POST',
      workspace: true,
      body: {'alias': alias},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> createProductUnitConversion(
    String businessId,
    String productId, {
    required String fromUnitId,
    required String toUnitId,
    required String factor,
  }) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products/${Uri.encodeComponent(productId)}/unit-conversions',
      method: 'POST',
      workspace: true,
      body: {'from_unit_id': fromUnitId, 'to_unit_id': toUnitId, 'conversion_factor': factor},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> supplierPriceHistory(String businessId, String productId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products/${Uri.encodeComponent(productId)}/supplier-prices',
      workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> createSupplierPrice(
    String businessId,
    String productId, {
    required String supplierId,
    required String unitId,
    required String quotedPrice,
    required String currency,
    required bool taxInclusive,
    String quantity = '1',
    String discountPerUnit = '0',
    String? sourceFileId,
    int? sourceRowNumber,
  }) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/products/${Uri.encodeComponent(productId)}/supplier-prices',
      method: 'POST',
      workspace: true,
      body: {
        'supplier_id': supplierId,
        'unit_id': unitId,
        'quoted_price': quotedPrice,
        'quantity': quantity,
        'discount_per_unit': discountPerUnit,
        'currency': currency,
        'tax_inclusive': taxInclusive,
        'observed_at': DateTime.now().toUtc().toIso8601String(),
        if (sourceFileId != null) 'source_file_id': sourceFileId,
        if (sourceRowNumber != null) 'source_row_number': sourceRowNumber,
      },
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> suppliers(String businessId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/suppliers',
      workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> createSupplier(String businessId, {required String code, required String displayName}) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/suppliers',
      method: 'POST',
      workspace: true,
      body: {'code': code, 'display_name': displayName},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> customers(String businessId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/customers',
      workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> createCustomer(String businessId, {required String code, required String displayName}) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/customers',
      method: 'POST',
      workspace: true,
      body: {'code': code, 'display_name': displayName},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> csvPreview(String fileId) async {
    final response = await _request(
      '/workspace/files/${Uri.encodeComponent(fileId)}/csv-preview',
      workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> startDocumentIntake(String businessId, String fileId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(fileId)}/intake',
      method: 'POST', workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> documents(String businessId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents', workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> document(String businessId, String documentId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}',
      workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> saveDocumentReview(String businessId, String documentId, Map<String, dynamic> review) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}/review',
      method: 'PUT', workspace: true, body: review,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> approveDocument(String businessId, String documentId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}/approve',
      method: 'POST', workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> rejectDocument(String businessId, String documentId, String reason) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}/reject',
      method: 'POST', workspace: true, body: {'reason': reason},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> extractDocument(String businessId, String documentId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}/extract',
      method: 'POST', workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> documentHistory(String businessId, String documentId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/documents/${Uri.encodeComponent(documentId)}/history',
      workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  Future<Map<String, dynamic>> featureAccess(String featureKey) async {
    final response = await _request(
      '/workspace/features/${Uri.encodeComponent(featureKey)}',
      workspace: true,
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<Map<String, dynamic>> health() async {
    return _request('/health/live');
  }


  Future<Map<String, dynamic>> askDecisionAssistant(
    String businessId, {required String question, required String from, required String to}
  ) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/decision-assistant/ask',
      method: 'POST', workspace: true,
      body: {'question': question, 'from': from, 'to': to},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<void> decisionAssistantFeedback(String businessId, String messageId, String rating) async {
    await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/decision-assistant/messages/${Uri.encodeComponent(messageId)}/feedback',
      method: 'POST', workspace: true, body: {'rating': rating},
    );
  }

  Future<Map<String, dynamic>> decideAssistantProposal(String businessId, String proposalId, String decision) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/decision-assistant/proposals/${Uri.encodeComponent(proposalId)}/decision',
      method: 'POST', workspace: true, body: {'decision': decision},
    );
    return response['data'] as Map<String, dynamic>;
  }

  Future<List<dynamic>> decisionAssistantHistory(String businessId) async {
    final response = await _request(
      '/workspace/businesses/${Uri.encodeComponent(businessId)}/decision-assistant/conversations',
      workspace: true,
    );
    return response['data'] as List<dynamic>;
  }

  void close() => _http.close();
}
