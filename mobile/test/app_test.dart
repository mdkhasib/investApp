import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:investor_app/core/fmt.dart';
import 'package:investor_app/core/l10n.dart';
import 'package:investor_app/core/state.dart';
import 'package:investor_app/main.dart';
import 'package:investor_app/screens/auth.dart';
import 'package:provider/provider.dart';

void main() {
  test('money uses South Asian digit grouping and drops .00', () {
    expect(money('200000.00'), '2,00,000');
    expect(money('7600.50'), '7,600.50');
    expect(money(null), '0');
    expect(percent('3.456', digits: 2), '3.46%');
  });

  test('translations fall back to English, then to the key', () {
    expect(translate('bn', 'login'), 'লগ ইন');
    expect(translate('en', 'login'), 'Log in');
    expect(translate('bn', 'no_such_key'), 'no_such_key');
  });

  testWidgets('shows the login screen when signed out and can switch to register', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.0;
    addTearDown(tester.view.reset);
    final state = AppState()..ready = true;
    await tester.pumpWidget(ChangeNotifierProvider<AppState>.value(value: state, child: const InvestorApp()));
    await tester.pumpAndSettle();
    expect(find.text('লগ ইন'), findsOneWidget); // default language is Bangla
    await tester.tap(find.text('English'));
    await tester.pumpAndSettle();
    expect(find.text('Log in'), findsOneWidget);
    await tester.tap(find.text('New here? Create an account'));
    await tester.pumpAndSettle();
    expect(find.text('Full name'), findsOneWidget);
    // the account type: investors by default, business owners can choose their own
    expect(find.text('Track investments, groups and business ratings'), findsOneWidget);
    await tester.tap(find.text('Business owner'));
    await tester.pumpAndSettle();
    expect(find.text('Claim my business and post news and offers'), findsOneWidget);
  });

  testWidgets('the code screen shows the number, the test code and a resend countdown', (tester) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.0;
    addTearDown(tester.view.reset);
    final state = AppState()..ready = true..lang = 'en';
    await tester.pumpWidget(ChangeNotifierProvider<AppState>.value(
      value: state,
      child: const InvestorApp(),
    ));
    await tester.pumpAndSettle();
    final nav = tester.state<NavigatorState>(find.byType(Navigator).first);
    nav.push(MaterialPageRoute(builder: (_) => const OtpScreen(phone: '01712345678', challenge: {'phone': '01712345678', 'resend_in': 60, 'dev_code': '482913'})));
    await tester.pumpAndSettle();
    expect(find.text('Confirm your phone'), findsOneWidget);
    expect(find.textContaining('01712345678'), findsOneWidget);
    expect(find.textContaining('482913'), findsOneWidget);
    expect(find.textContaining('Send a new code in 60s'), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    expect(find.textContaining('Send a new code in 57s'), findsOneWidget);
    await tester.tap(find.text('Fill it in'));
    await tester.pump();
    expect(find.textContaining('482913'), findsNWidgets(2)); // in the test banner and in the code box
    await tester.pump(const Duration(seconds: 60));
    expect(find.text('Send a new code'), findsOneWidget); // the countdown ended and the button is live
  });
}
