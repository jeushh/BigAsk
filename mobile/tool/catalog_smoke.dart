import 'dart:io';

import 'package:riceflow/api.dart';

Future<void> main() async {
  final password = Platform.environment['DEMO_PASSWORD'];
  if (password == null || password.isEmpty) {
    throw StateError('Set DEMO_PASSWORD for your local fictional accounts.');
  }
  final api = RiceFlowApi(
    baseUrl:
        Platform.environment['API_BASE_URL'] ?? 'http://127.0.0.1:8000/api/v1',
  );
  try {
    await api.login('buyer1@riceflow.test', password);
    Object? checkFailure;
    try {
      final stores = await api.businesses();
      if (stores.length != 1 || !stores.first.isDemo) {
        throw StateError('Expected one fictional buyer business.');
      }
      final products = await api.products(stores.first.id);
      final jasmine = products.singleWhere(
        (product) => product.name == 'Jasmine',
      );
      final expected = Platform.environment['EXPECTED_JASMINE_GRAMS'];
      if (expected != null && jasmine.availableGrams != int.parse(expected)) {
        throw StateError(
          'Catalog availability differs from the expected persisted stock.',
        );
      }
      stdout.writeln(
        'Authenticated buyer catalog: ${products.length} products; Jasmine ${jasmine.availableGrams} available grams.',
      );
    } catch (error) {
      checkFailure = error;
      rethrow;
    } finally {
      try {
        await api.logout();
        stdout.writeln('Token revoked.');
      } catch (_) {
        if (checkFailure == null) rethrow;
      }
    }
  } finally {
    api.close();
  }
}
