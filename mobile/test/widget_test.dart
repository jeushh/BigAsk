import 'dart:async';
import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:riceflow/api.dart';
import 'package:riceflow/main.dart';

class _StalledBodyClient extends http.BaseClient {
  final abortObserved = Completer<void>();
  final _body = StreamController<List<int>>();

  @override
  Future<http.StreamedResponse> send(http.BaseRequest request) async {
    final abortable = request as http.Abortable;
    abortable.abortTrigger!.then((_) {
      if (!abortObserved.isCompleted) abortObserved.complete();
      if (!_body.isClosed) _body.close();
    });
    return http.StreamedResponse(_body.stream, 200);
  }

  @override
  void close() {
    if (!_body.isClosed) _body.close();
  }
}

void main() {
  testWidgets('pilot login displays the authenticated live catalog', (
    tester,
  ) async {
    final api = RiceFlowApi(
      client: MockClient((request) async {
        if (request.url.path.endsWith('/login')) {
          return http.Response(
            jsonEncode({'token': 'fictional-test-token'}),
            200,
          );
        }
        expect(request.headers['Authorization'], 'Bearer fictional-test-token');
        if (request.url.path.endsWith('/businesses')) {
          return http.Response(
            jsonEncode({
              'data': [
                {'id': 1, 'name': 'Fictional store', 'is_demo': true},
              ],
              'last_page': 1,
            }),
            200,
          );
        }
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 1,
                'name': 'Jasmine',
                'sack_grams': 25000,
                'price_centavos': 125000,
                'available_grams': 50000,
              },
            ],
            'last_page': 1,
          }),
          200,
        );
      }),
    );
    await tester.pumpWidget(RiceFlowApp(api: api));
    await tester.enterText(
      find.byType(EditableText).at(0),
      'buyer1@riceflow.test',
    );
    await tester.enterText(
      find.byType(EditableText).at(1),
      'fictional-test-password',
    );
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    expect(find.text('Jasmine'), findsOneWidget);
    expect(find.text('25 kg sack · 50 kg available'), findsOneWidget);
    expect(find.text('Fictional demo data'), findsOneWidget);
  });

  testWidgets('replacing the API resets the authenticated catalog session', (
    tester,
  ) async {
    final firstApi = RiceFlowApi(
      client: MockClient((request) async {
        if (request.url.path.endsWith('/login')) {
          return http.Response(jsonEncode({'token': 'first-token'}), 200);
        }
        if (request.url.path.endsWith('/businesses')) {
          return http.Response(
            jsonEncode({
              'data': [
                {'id': 1, 'name': 'First store', 'is_demo': true},
              ],
              'last_page': 1,
            }),
            200,
          );
        }
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 1,
                'name': 'First store rice',
                'sack_grams': 25000,
                'price_centavos': 125000,
                'available_grams': 25000,
              },
            ],
            'last_page': 1,
          }),
          200,
        );
      }),
    );
    final secondApi = RiceFlowApi(
      client: MockClient((_) async => http.Response('', 500)),
    );
    await tester.pumpWidget(RiceFlowApp(api: firstApi));
    await tester.enterText(
      find.byType(EditableText).at(0),
      'buyer@example.test',
    );
    await tester.enterText(
      find.byType(EditableText).at(1),
      'fictional-test-password',
    );
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();
    expect(find.text('First store rice'), findsOneWidget);

    await tester.pumpWidget(RiceFlowApp(api: secondApi));
    await tester.pumpAndSettle();
    expect(find.text('Sign in'), findsOneWidget);
    expect(find.text('First store rice'), findsNothing);
    secondApi.close();
  });
  test('API pagination retains all catalog products', () async {
    final api = RiceFlowApi(
      client: MockClient((request) async {
        final page = int.parse(request.url.queryParameters['page']!);
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': page,
                'name': 'Rice $page',
                'sack_grams': 25000,
                'price_centavos': 125000,
                'available_grams': 25000,
              },
            ],
            'last_page': 2,
          }),
          200,
        );
      }),
    );
    expect((await api.products(1)).length, 2);
    api.close();
  });
  test('API validation messages remain useful', () async {
    final api = RiceFlowApi(
      client: MockClient(
        (_) async => http.Response(
          jsonEncode({
            'errors': {
              'email': ['Invalid pilot credentials.'],
            },
          }),
          422,
        ),
      ),
    );
    await expectLater(
      api.login('wrong@example.test', 'wrong'),
      throwsA(isA<ApiException>()),
    );
    api.close();
  });

  test('API connection and address failures have readable messages', () async {
    final offlineApi = RiceFlowApi(
      baseUrl: 'http://example.test/api/v1',
      client: MockClient(
        (_) async => throw http.ClientException(
          'SocketException: connection refused',
          Uri.parse('http://example.test/api/v1/businesses'),
        ),
      ),
    );
    await expectLater(
      offlineApi.businesses(),
      throwsA(
        isA<ApiException>().having(
          (error) => error.message,
          'message',
          'Could not connect to the server. Check your connection and try again.',
        ),
      ),
    );
    offlineApi.close();

    final invalidAddressApi = RiceFlowApi(
      baseUrl: 'http://[invalid',
      client: MockClient(
        (_) async => fail('Invalid URI must fail before send.'),
      ),
    );
    await expectLater(
      invalidAddressApi.businesses(),
      throwsA(
        isA<ApiException>().having(
          (error) => error.message,
          'message',
          'The API server address is invalid.',
        ),
      ),
    );
    invalidAddressApi.close();
  });

  test(
    'API timeout covers a stalled response body and aborts the request',
    () async {
      final client = _StalledBodyClient();
      final api = RiceFlowApi(
        client: client,
        requestTimeout: const Duration(milliseconds: 20),
      );

      await expectLater(api.businesses(), throwsA(isA<ApiException>()));
      await client.abortObserved.future;
      expect(client.abortObserved.isCompleted, isTrue);
      api.close();
    },
  );

  test('a pending logout does not clear a newer login token', () async {
    final logoutResponse = Completer<void>();
    var loginCount = 0;
    String? catalogAuthorization;
    final api = RiceFlowApi(
      client: MockClient((request) async {
        if (request.url.path.endsWith('/login')) {
          loginCount++;
          return http.Response(
            jsonEncode({'token': loginCount == 1 ? 'old-token' : 'new-token'}),
            200,
          );
        }
        if (request.url.path.endsWith('/logout')) {
          await logoutResponse.future;
          return http.Response('', 204);
        }
        catalogAuthorization = request.headers['Authorization'];
        return http.Response(jsonEncode({'data': [], 'last_page': 1}), 200);
      }),
    );

    await api.login('buyer@example.test', 'fictional-test-password');
    final pendingLogout = api.logout();
    await api.login('buyer@example.test', 'fictional-test-password');
    logoutResponse.complete();
    await pendingLogout;
    await api.businesses();

    expect(catalogAuthorization, 'Bearer new-token');
    api.close();
  });

  testWidgets('failed store switch keeps the selected store with its catalog', (
    tester,
  ) async {
    var firstStoreCatalogRequests = 0;
    final api = RiceFlowApi(
      client: MockClient((request) async {
        if (request.url.path.endsWith('/login')) {
          return http.Response(
            jsonEncode({'token': 'fictional-test-token'}),
            200,
          );
        }
        if (request.url.path.endsWith('/businesses')) {
          return http.Response(
            jsonEncode({
              'data': [
                {'id': 1, 'name': 'Store A', 'is_demo': true},
                {'id': 2, 'name': 'Store B', 'is_demo': true},
              ],
              'last_page': 1,
            }),
            200,
          );
        }
        if (request.url.path.endsWith('/businesses/2/products')) {
          return http.Response(jsonEncode({'message': 'Unavailable'}), 503);
        }
        firstStoreCatalogRequests++;
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 1,
                'name': 'Jasmine from A',
                'sack_grams': 25000,
                'price_centavos': 125000,
                'available_grams': 50000,
              },
            ],
            'last_page': 1,
          }),
          200,
        );
      }),
    );
    await tester.pumpWidget(RiceFlowApp(api: api));
    await tester.enterText(
      find.byType(EditableText).at(0),
      'buyer@example.test',
    );
    await tester.enterText(
      find.byType(EditableText).at(1),
      'fictional-test-password',
    );
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();

    await tester.tap(find.byType(DropdownButton<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Store B').last);
    await tester.pumpAndSettle();

    expect(find.text('Store A'), findsOneWidget);
    expect(find.text('Jasmine from A'), findsOneWidget);
    expect(find.textContaining('Cannot refresh stock.'), findsOneWidget);
    expect(firstStoreCatalogRequests, 1);
    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();
    expect(firstStoreCatalogRequests, 2);
    expect(find.text('Jasmine from A'), findsOneWidget);
    api.close();
  });

  testWidgets('initial catalog failure still allows choosing another store', (
    tester,
  ) async {
    final api = RiceFlowApi(
      client: MockClient((request) async {
        if (request.url.path.endsWith('/login')) {
          return http.Response(
            jsonEncode({'token': 'fictional-test-token'}),
            200,
          );
        }
        if (request.url.path.endsWith('/businesses')) {
          return http.Response(
            jsonEncode({
              'data': [
                {'id': 1, 'name': 'Store A', 'is_demo': true},
                {'id': 2, 'name': 'Store B', 'is_demo': true},
              ],
              'last_page': 1,
            }),
            200,
          );
        }
        if (request.url.path.endsWith('/businesses/1/products')) {
          return http.Response(jsonEncode({'message': 'Unavailable'}), 503);
        }
        return http.Response(
          jsonEncode({
            'data': [
              {
                'id': 2,
                'name': 'Dinorado from B',
                'sack_grams': 25000,
                'price_centavos': 135000,
                'available_grams': 25000,
              },
            ],
            'last_page': 1,
          }),
          200,
        );
      }),
    );
    await tester.pumpWidget(RiceFlowApp(api: api));
    await tester.enterText(
      find.byType(EditableText).at(0),
      'buyer@example.test',
    );
    await tester.enterText(
      find.byType(EditableText).at(1),
      'fictional-test-password',
    );
    await tester.tap(find.text('Sign in'));
    await tester.pumpAndSettle();

    expect(find.text('Store A'), findsOneWidget);
    expect(find.textContaining('Cannot refresh stock.'), findsOneWidget);
    await tester.tap(find.byType(DropdownButton<int>));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Store B').last);
    await tester.pumpAndSettle();

    expect(find.text('Store B'), findsOneWidget);
    expect(find.text('Dinorado from B'), findsOneWidget);
    api.close();
  });
}
