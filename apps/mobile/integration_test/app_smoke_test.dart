import 'package:flutter_test/flutter_test.dart';
import 'package:integration_test/integration_test.dart';
import 'package:profitlens_mobile/main.dart';

void main() {
  IntegrationTestWidgetsFlutterBinding.ensureInitialized();

  testWidgets('ProfitLens foundation launches on Android', (tester) async {
    await tester.pumpWidget(const ProfitLensApp());
    expect(find.text('ProfitLens'), findsOneWidget);
    expect(find.textContaining('makes and loses money'), findsOneWidget);
    await tester.pump(const Duration(milliseconds: 250));
  });
}
