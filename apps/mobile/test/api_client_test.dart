import 'dart:io';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:profitlens_mobile/api/profitlens_api_client.dart';

class MemorySessionStore implements ProfitLensSessionStore {
  final Map<String, String> values = {};

  @override
  Future<String?> read({required String key}) async => values[key];

  @override
  Future<void> write({required String key, required String value}) async {
    values[key] = value;
  }

  @override
  Future<void> delete({required String key}) async {
    values.remove(key);
  }
}

http.Response jsonResponse(Object body, [int status = 200]) => http.Response(
      jsonEncode(body),
      status,
      headers: {'content-type': 'application/json'},
    );

void main() {
  group('ProfitLens Android API client', () {
    test('executes authenticated account, workspace, business and session flows', () async {
      final storage = MemorySessionStore();
      final requests = <http.Request>[];
      final mock = MockClient((request) async {
        requests.add(request);
        final path = request.url.path;

        if (path.endsWith('/auth/register')) {
          return jsonResponse({
            'data': {
              'user': {'id': 'u-1', 'email': 'owner@example.com', 'display_name': 'Owner'}
            }
          }, 201);
        }
        if (path.endsWith('/auth/login')) {
          return jsonResponse({
            'data': {
              'token': 'test-access-token',
              'expires_at': '2099-01-01T00:00:00Z',
              'user': {'id': 'u-1', 'email': 'owner@example.com', 'display_name': 'Owner'}
            }
          });
        }
        if (path.endsWith('/me')) {
          return jsonResponse({
            'data': {'id': 'u-1', 'email': 'owner@example.com', 'display_name': 'Owner'}
          });
        }
        if (path.endsWith('/workspaces') && request.method == 'POST') {
          return jsonResponse({
            'data': {'workspace_id': 'w-1', 'name': 'Retail', 'base_currency': 'INR'}
          }, 201);
        }
        if (path.endsWith('/workspaces')) {
          return jsonResponse({
            'data': [
              {'workspace_id': 'w-1', 'name': 'Retail', 'base_currency': 'INR'}
            ]
          });
        }
        if (path.endsWith('/workspace/businesses')) {
          return jsonResponse({
            'data': [
              {'id': 'b-1', 'legal_name': 'Retail Store'}
            ]
          });
        }
        if (path.endsWith('/workspace/units') && request.method == 'POST') return jsonResponse({'data': {'id': 'u-2', 'unit_code': 'BOX', 'display_name': 'Box', 'dimension_key': 'COUNT'}}, 201);
        if (path.endsWith('/workspace/units')) return jsonResponse({'data': [{'id': 'u-1', 'unit_code': 'EA', 'display_name': 'Each', 'dimension_key': 'COUNT'}]});
        if (path.endsWith('/products/p-1/aliases')) return jsonResponse({'data': {'id': 'alias-1', 'product_id': 'p-1', 'alias': 'Milk Pack', 'normalized_alias': 'milk pack'}}, 201);
        if (path.endsWith('/products/p-1/unit-conversions')) return jsonResponse({'data': {'id': 'conversion-1', 'status': 'CONFIRMED'}}, 201);
        if (path.endsWith('/products/p-1/supplier-prices') && request.method == 'POST') return jsonResponse({'data': {'id': 'price-1', 'status': 'CONFIRMED'}}, 201);
        if (path.endsWith('/products/p-1/supplier-prices')) return jsonResponse({'data': {'product_id': 'p-1', 'prices': [], 'summary': {'observation_count': 0}}});
        if (path.endsWith('/products') && request.method == 'POST') return jsonResponse({'data': {'id': 'p-2', 'name': 'Product Two', 'base_unit_id': 'u-1', 'status': 'ACTIVE'}}, 201);
        if (path.endsWith('/products')) return jsonResponse({'data': [{'id': 'p-1', 'name': 'Product One', 'base_unit_id': 'u-1', 'status': 'ACTIVE'}]});
        if (path.endsWith('/suppliers') && request.method == 'POST') return jsonResponse({'data': {'id': 's-2', 'code': 'SUP-2', 'display_name': 'Supplier Two', 'status': 'ACTIVE'}}, 201);
        if (path.endsWith('/suppliers')) return jsonResponse({'data': [{'id': 's-1', 'code': 'SUP-1', 'display_name': 'Supplier One', 'status': 'ACTIVE'}]});
        if (path.endsWith('/customers') && request.method == 'POST') return jsonResponse({'data': {'id': 'c-2', 'code': 'CUS-2', 'display_name': 'Customer Two', 'status': 'ACTIVE'}}, 201);
        if (path.endsWith('/customers')) return jsonResponse({'data': [{'id': 'c-1', 'code': 'CUS-1', 'display_name': 'Customer One', 'status': 'ACTIVE'}]});
        if (path.endsWith('/workspace/files/f-1/csv-preview')) {
          return jsonResponse({'data': {'file_id': 'f-1', 'file_name': 'stock.csv', 'columns': ['SKU', 'Quantity'], 'rows': [{'row_number': 2, 'values': {'SKU': 'A-1', 'Quantity': '5'}, 'validation_state': 'REVIEW_REQUIRED', 'errors': []}], 'preview_only': true, 'posting_enabled': false}});
        }
        if (path.endsWith('/workspace/files')) {
          return jsonResponse({'data': [{'id': 'f-1', 'file_name': 'invoice.pdf', 'status': 'AVAILABLE'}]});
        }
        if (path.endsWith('/workspace/features/F1')) {
          return jsonResponse({
            'data': {'feature_key': 'F1', 'enabled': true}
          });
        }
        if (path.endsWith('/auth/sessions/s-1')) {
          return jsonResponse({'data': {'revoked': true}});
        }
        if (path.endsWith('/auth/sessions')) {
          return jsonResponse({
            'data': [
              {'id': 's-1', 'device_name': 'Android'}
            ]
          });
        }
        if (path.endsWith('/auth/logout')) {
          return jsonResponse({'data': {'revoked': true}});
        }
        return jsonResponse({'error': {'code': 'NOT_FOUND', 'message': 'Not found'}}, 404);
      });
      final api = ProfitLensApiClient(
        baseUrl: 'https://api.test/api/v1',
        httpClient: mock,
        sessionStore: storage,
      );

      await api.register(
        email: 'owner@example.com',
        displayName: 'Owner',
        password: 'a-very-long-secret',
      );
      expect(await api.login(email: 'owner@example.com', password: 'a-very-long-secret'),
          containsPair('id', 'u-1'));
      expect(storage.values['profitlens_access_token'], 'test-access-token');
      expect(await api.currentUser(), containsPair('id', 'u-1'));
      expect(await api.workspaces(), hasLength(1));
      await api.createWorkspace(name: 'Retail', baseCurrency: 'INR');
      await api.selectWorkspace('w-1');
      expect(await api.businesses(), hasLength(1));
      expect(await api.files(), hasLength(1));
      expect(await api.csvPreview('f-1'), containsPair('preview_only', true));
      expect(await api.units(), hasLength(1));
      expect((await api.createUnit(code: 'BOX', displayName: 'Box', dimensionKey: 'COUNT'))['id'], 'u-2');
      expect(await api.products('b-1'), hasLength(1));
      expect((await api.createProduct('b-1', sku: 'SKU-2', name: 'Product Two', baseUnitId: 'u-1'))['id'], 'p-2');
      expect((await api.supplierPriceHistory('b-1', 'p-1'))['product_id'], 'p-1');
      expect((await api.createSupplierPrice('b-1', 'p-1', supplierId: 's-1', unitId: 'u-1', quotedPrice: '12.50', currency: 'INR', taxInclusive: true, quantity: '10', discountPerUnit: '0.50'))['id'], 'price-1');
      expect(await api.suppliers('b-1'), hasLength(1));
      expect(await api.customers('b-1'), hasLength(1));
      expect((await api.createSupplier('b-1', code: 'SUP-2', displayName: 'Supplier Two'))['id'], 's-2');
      expect((await api.createCustomer('b-1', code: 'CUS-2', displayName: 'Customer Two'))['id'], 'c-2');
      expect(await api.featureAccess('F1'), containsPair('enabled', true));
      expect(await api.sessions(), hasLength(1));
      expect(await api.revokeSession('s-1'), isTrue);
      await api.logout();

      final meRequest = requests.firstWhere((request) => request.url.path.endsWith('/me'));
      expect(meRequest.headers['authorization'], 'Bearer test-access-token');
      final businessRequest = requests.firstWhere(
        (request) => request.url.path.endsWith('/workspace/businesses'),
      );
      expect(businessRequest.headers['x-workspace-id'], 'w-1');
      expect(storage.values, isEmpty);
      api.close();
    });

    test('clears persisted session when API rejects an expired token', () async {
      final storage = MemorySessionStore()
        ..values['profitlens_access_token'] = 'expired-token'
        ..values['profitlens_access_token_expires_at'] = '2099-01-01T00:00:00Z'
        ..values['profitlens_active_workspace'] = 'w-1';
      final api = ProfitLensApiClient(
        baseUrl: 'https://api.test/api/v1',
        httpClient: MockClient((_) async => jsonResponse({
          'error': {'code': 'UNAUTHENTICATED', 'message': 'Authentication is required.'}
        }, 401)),
        sessionStore: storage,
      );

      await expectLater(
        api.currentUser(),
        throwsA(isA<ProfitLensApiException>().having((error) => error.statusCode, 'statusCode', 401)),
      );
      expect(storage.values, isEmpty);
      api.close();
    });

    test('clears a locally expired token before making a network request', () async {
      final storage = MemorySessionStore()
        ..values['profitlens_access_token'] = 'expired-token'
        ..values['profitlens_access_token_expires_at'] = '2000-01-01T00:00:00Z'
        ..values['profitlens_active_workspace'] = 'w-1';
      var calls = 0;
      final api = ProfitLensApiClient(
        baseUrl: 'https://api.test/api/v1',
        httpClient: MockClient((_) async {
          calls += 1;
          return jsonResponse({'data': {}});
        }),
        sessionStore: storage,
      );

      await expectLater(
        api.currentUser(),
        throwsA(isA<ProfitLensApiException>()
            .having((error) => error.code, 'code', 'SESSION_EXPIRED')),
      );
      expect(calls, 0);
      expect(storage.values, isEmpty);
      api.close();
    });


    test('creates a business profile and uploads a file as multipart with workspace authorization', () async {
      final storage = MemorySessionStore()
        ..values['profitlens_access_token'] = 'test-token'
        ..values['profitlens_access_token_expires_at'] = '2099-01-01T00:00:00Z'
        ..values['profitlens_active_workspace'] = 'w-1';
      final requests = <http.BaseRequest>[];
      final mock = MockClient((request) async {
        requests.add(request);
        if (request.url.path.endsWith('/workspace/businesses')) {
          return jsonResponse({
            'data': {
              'id': 'b-1',
              'business_code': 'MAIN',
              'legal_name': 'Main Store',
              'timezone_name': 'Asia/Kolkata',
              'status': 'ACTIVE',
            }
          }, 201);
        }
        if (request.url.path.endsWith('/workspace/files')) {
          return jsonResponse({
            'data': {
              'id': 'f-1',
              'business_id': 'b-1',
              'file_name': 'inventory.csv',
              'mime_type': 'text/csv',
              'file_size_bytes': 12,
              'sha256': 'a' * 64,
            }
          }, 201);
        }
        return jsonResponse({'error': {'code': 'NOT_FOUND', 'message': 'Not found'}}, 404);
      });
      final api = ProfitLensApiClient(
        baseUrl: 'https://api.test/api/v1',
        httpClient: mock,
        sessionStore: storage,
      );
      final business = await api.createBusiness(
        businessCode: 'MAIN',
        legalName: 'Main Store',
        timezoneName: 'Asia/Kolkata',
      );
      expect(business['id'], 'b-1');

      final temp = await Directory.systemTemp.createTemp('profitlens-upload-test-');
      final source = File('${temp.path}/inventory.csv');
      await source.writeAsString('sku,quantity\nA1,5\n');
      try {
        final uploaded = await api.uploadWorkspaceFile(source, businessId: 'b-1');
        expect(uploaded['id'], 'f-1');
        final request = requests.where((item) => item.url.path.endsWith('/workspace/files')).single;
        expect(request, isA<http.Request>());
        final sent = request as http.Request;
        expect(sent.headers['x-workspace-id'], 'w-1');
        expect(sent.headers['authorization'], 'Bearer test-token');
        expect(sent.headers['content-type'], startsWith('multipart/form-data; boundary='));
        final multipartBody = utf8.decode(sent.bodyBytes);
        expect(multipartBody, contains('name="business_id"'));
        expect(multipartBody, contains('b-1'));
        expect(multipartBody, contains('filename="inventory.csv"'));
      } finally {
        await temp.delete(recursive: true);
        api.close();
      }
    });

  });
}
