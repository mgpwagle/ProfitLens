import 'package:flutter_test/flutter_test.dart';
import 'package:profitlens_mobile/main.dart';

void main() {
  testWidgets('foundation screen shows ProfitLens identity', (tester) async {
    await tester.pumpWidget(const ProfitLensApp());
    expect(find.text('ProfitLens'), findsOneWidget);
    expect(find.textContaining('makes and loses money'), findsOneWidget);
  });
}
