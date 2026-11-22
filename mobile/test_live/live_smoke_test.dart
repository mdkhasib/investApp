// ignore_for_file: invalid_use_of_visible_for_testing_member
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:investor_app/core/state.dart';
import 'package:investor_app/main.dart';
import 'package:investor_app/screens/businesses.dart';
import 'package:investor_app/screens/groups.dart';
import 'package:investor_app/screens/investments.dart';
import 'package:investor_app/screens/more.dart';
import 'package:investor_app/screens/reports.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Needs the seeded Laravel server on 127.0.0.1:8000 (php artisan migrate:fresh --seed && php artisan serve).
void main() {
  late AppState state;

  Future<void> settle(WidgetTester t, {int ms = 1500}) async {
    // Real network IO completes outside the fake-async zone, so alternate real waiting and pumping.
    for (var i = 0; i < ms ~/ 150; i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 150)));
      await t.pump(const Duration(milliseconds: 50));
    }
  }

  Future<void> show(WidgetTester t, Widget w) async {
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(
      value: state,
      child: MaterialApp(home: w),
    ));
    await settle(t);
    expect(t.takeException(), isNull);
  }

  setUpAll(() async {
    HttpOverrides.global = null;
    SharedPreferences.setMockInitialValues({'baseUrl': 'http://127.0.0.1:8000/api/v1', 'lang': 'en'});
  });

  testWidgets('real API: every main screen renders without errors', (t) async {
    state = AppState();
    await t.runAsync(() async {
      await state.init();
      await state.login('01711111111', 'password123');
    });
    expect(state.signedIn, true);

    // The full app shell with its five tabs
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: state, child: const InvestorApp()));
    await settle(t, ms: 4500);
    expect(t.takeException(), isNull);
    expect(find.textContaining('400,000'.replaceAll(',', '')), findsNothing); // formatted with Indian grouping instead
    expect(find.text('৳ 4,00,000'), findsWidgets);
    for (final label in ['My Investments', 'Businesses', 'Reports', 'Profile']) {
      await t.tap(find.text(label).last);
      await settle(t);
      expect(t.takeException(), isNull, reason: label);
    }

    await show(t, const InvestmentDetailScreen(id: 1));
    expect(find.text('Shop A'), findsWidgets);
    await show(t, const BusinessProfileScreen(id: 2));
    await show(t, const NotificationsScreen());
    await show(t, const InvitationsScreen());
    await show(t, const MyReviewsScreen());
    await show(t, const ReportsScreen());
    await show(t, const AddInvestmentScreen());

    // Group B: all six tabs
    await show(t, const GroupDetailScreen(id: 1));
    expect(find.textContaining('20.00%'), findsWidgets);
    for (final tab in ['Members & shares', 'Ledger', 'Chat', 'Documents', 'Report']) {
      await t.tap(find.text(tab).first);
      await settle(t);
      expect(t.takeException(), isNull, reason: tab);
    }
    await t.pumpWidget(const SizedBox());
  });
}
