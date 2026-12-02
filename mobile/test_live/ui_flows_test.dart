// ignore_for_file: invalid_use_of_visible_for_testing_member
import 'dart:io';

import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:investor_app/core/state.dart';
import 'package:investor_app/core/widgets.dart';
import 'package:investor_app/main.dart';
import 'package:investor_app/screens/businesses.dart';
import 'package:investor_app/screens/groups.dart';
import 'package:investor_app/screens/investments.dart';
import 'package:investor_app/screens/reports.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';

/// Taps through every screen of the app against the real, freshly seeded Laravel API.
///   php artisan migrate:fresh --seed && php artisan serve --host=0.0.0.0
///   flutter test test_live/ui_flows_test.dart
const base = 'http://127.0.0.1:8000/api/v1';
const pass = 'password123';

void main() {
  setUpAll(() => HttpOverrides.global = null);

  Future<void> settle(WidgetTester t, {int ms = 900}) async {
    for (var i = 0; i < (ms / 150).ceil(); i++) {
      await t.runAsync(() => Future<void>.delayed(const Duration(milliseconds: 150)));
      await t.pump(const Duration(milliseconds: 50));
    }
  }

  void noErr(WidgetTester t, String reason) => expect(t.takeException(), isNull, reason: reason);

  void tall(WidgetTester t) {
    t.view.physicalSize = const Size(1080, 3200);
    t.view.devicePixelRatio = 2.0;
    addTearDown(t.view.reset);
    // Flutter's own TabBarView can trip a debug-only "markNeedsBuild during build" assertion while it
    // re-syncs after a rebuild; it is not an app error and does not exist in release builds.
    final original = FlutterError.onError;
    FlutterError.onError = (details) {
      if (details.toString().contains('_TabStyle')) return;
      original?.call(details);
    };
    addTearDown(() => FlutterError.onError = original);
  }

  Future<AppState> signedIn(WidgetTester t, {String phone = '01711111111', Widget? home}) async {
    tall(t);
    SharedPreferences.setMockInitialValues({'baseUrl': base, 'lang': 'en'});
    final s = AppState();
    await t.runAsync(() async {
      await s.init();
      await s.login(phone, pass);
    });
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: s, child: home == null ? const InvestorApp() : MaterialApp(home: home)));
    await settle(t, ms: 3000);
    noErr(t, 'start');
    return s;
  }

  // The PHP dev server is single threaded, so a screen may take a few seconds to fill: wait for it.
  Future<void> waitFor(WidgetTester t, Finder f, {int seconds = 8}) async {
    bool missing() {
      try {
        return f.evaluate().isEmpty;
      } catch (_) {
        return true; // e.g. `.first` of a finder that has no match yet
      }
    }

    for (var i = 0; i < seconds * 6 && missing(); i++) {
      await settle(t, ms: 150);
    }
  }

  void printToasts(String after) {
    for (final w in find.byType(SnackBar).evaluate()) {
      final texts = find.descendant(of: find.byWidget(w.widget), matching: find.byType(Text)).evaluate().map((e) => (e.widget as Text).data).join(' | ');
      debugPrint('   [toast after $after] $texts');
    }
  }

  Future<void> tap(WidgetTester t, Finder f, String what, {int ms = 900}) async {
    // Only widgets the user could really touch: the vertical Stepper keeps every step in the tree.
    final visible = f.hitTestable();
    await waitFor(t, f);
    var touchable = false;
    try {
      touchable = visible.evaluate().isNotEmpty;
    } catch (_) {}
    if (!touchable) {
      try {
        await t.ensureVisible(f.first); // scrolls tab bars / chip rows like a user would
        await t.pump(const Duration(milliseconds: 300));
      } catch (_) {}
    }
    await waitFor(t, visible);
    var count = 0;
    try {
      count = visible.evaluate().length;
    } catch (_) {}
    expect(count, greaterThan(0), reason: 'nothing tappable for: $what');
    await t.tap(visible.first);
    await settle(t, ms: ms);
    printToasts(what);
    noErr(t, 'after tapping $what');
  }

  Future<void> tapText(WidgetTester t, String text, {int ms = 900}) => tap(t, find.text(text), '"$text"', ms: ms);
  Future<void> tapIcon(WidgetTester t, IconData i, {int ms = 900}) => tap(t, find.byIcon(i), 'icon $i', ms: ms);
  Future<void> tapButton(WidgetTester t, String label, {int ms = 1200}) => tap(t, find.widgetWithText(BusyButton, label), 'button "$label"', ms: ms);
  Future<void> tapNav(WidgetTester t, String label) => tap(t, find.descendant(of: find.byType(NavigationBar), matching: find.text(label)), 'nav "$label"');

  Future<void> enter(WidgetTester t, String label, String text) async {
    final f = find.widgetWithText(TextFormField, label).hitTestable();
    await waitFor(t, f, seconds: 5);
    var count = 0;
    try {
      count = f.evaluate().length;
    } catch (_) {}
    expect(count, greaterThan(0), reason: 'no visible field "$label"');
    await t.enterText(f.first, text);
    await t.pump();
  }

  Future<void> sees(WidgetTester t, String text, {String? why}) async {
    await waitFor(t, find.textContaining(text), seconds: 14);
    printToasts('check "$text"');
    expect(find.textContaining(text), findsWidgets, reason: why ?? 'expected to see "$text"');
  }

  testWidgets('auth: language, register, logout, wrong password, login', (t) async {
    tall(t);
    SharedPreferences.setMockInitialValues({'baseUrl': base});
    final s = AppState();
    await t.runAsync(s.init);
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: s, child: const InvestorApp()));
    await settle(t);
    await sees(t, 'লগ ইন');
    await tapText(t, 'English');
    await sees(t, 'Log in');
    await tapText(t, 'New here? Create an account');
    final phone = '0188${DateTime.now().millisecondsSinceEpoch % 10000000}'.padRight(11, '0').substring(0, 11);
    await enter(t, 'Full name', 'Test Person');
    await enter(t, 'Phone number', phone);
    await enter(t, 'Password', 'secret12');
    await tapButton(t, 'Create account', ms: 3500);
    expect(s.signedIn, false, reason: 'the phone number must be confirmed with a code first');
    await sees(t, 'Confirm your phone');
    await t.enterText(find.widgetWithText(TextField, '6-digit code'), '12345');
    await tapButton(t, 'Confirm'); // five digits only
    expect(s.signedIn, false);
    await t.enterText(find.widgetWithText(TextField, '6-digit code'), '000000');
    await tapButton(t, 'Confirm', ms: 1800);
    expect(s.signedIn, false, reason: 'a wrong code must not sign in');
    await sees(t, 'not correct');
    await sees(t, 'Testing mode'); // the local server shows the code on screen
    await tapText(t, 'Fill it in');
    await tapButton(t, 'Confirm', ms: 3500);
    expect(s.signedIn, true, reason: 'the right code signs in');
    await sees(t, 'Total invested');
    await tapNav(t, 'Profile');
    await sees(t, 'Test Person');
    await tapText(t, 'Log out');
    await sees(t, 'Log in', why: 'back on login after logout');
    expect(s.signedIn, false);

    await enter(t, 'Phone number', '01711111111');
    await enter(t, 'Password', 'wrong-password');
    await tapButton(t, 'Log in');
    await sees(t, 'incorrect', why: 'wrong password message');
    expect(s.signedIn, false);
    await enter(t, 'Password', pass);
    await tapButton(t, 'Log in', ms: 3500);
    expect(s.signedIn, true);
    expect(s.user?['name'], 'Karim Hossain');
  }, skip: false);

  testWidgets('add investment: every Next button and Save', (t) async {
    final s = await signedIn(t);
    await tapNav(t, 'My Investments');
    await tapIcon(t, Icons.add);
    await tapText(t, 'Add investment');
    await sees(t, 'Business');

    // Step 1: Next without a business explains what is missing instead of doing nothing.
    await tapText(t, 'Next');
    await sees(t, 'Pick a business');
    await tapText(t, 'Pick a business');
    await sees(t, 'Rahman Traders');
    await tapText(t, 'Rahman Traders');
    await sees(t, 'Check the rating before you invest');
    await tapText(t, 'Next');

    // Step 2: empty amount is rejected with a message, then typing makes Next work.
    await tapText(t, 'Next');
    await sees(t, 'Amount: Required');
    await enter(t, 'Amount', '1,00,000'); // thousands separators are stripped as typed
    await enter(t, 'Title', 'Rahman test deal');
    await tapText(t, 'Next');

    // Step 3: deal terms
    await tapText(t, 'Next');
    await sees(t, 'Deal type');
    await enter(t, 'Rate %', '2');
    await tapText(t, 'Next');

    // Step 4: review + save
    await sees(t, 'Rahman Traders');
    await tapButton(t, 'Save', ms: 2500);
    await sees(t, 'Saved');
    final list = await t.runAsync(() => s.api.get('/investments', query: {'type': 'individual'}));
    final titles = (list['data'] as List).map((e) => e['title']).toList();
    expect(titles, contains('Rahman test deal'));
    final created = (list['data'] as List).firstWhere((e) => e['title'] == 'Rahman test deal');
    expect(created['metrics']['total_invested'], '100000.00');
  });

  testWidgets('investment detail: record payment, delete it, mark completed', (t) async {
    final s = await signedIn(t, home: const InvestmentDetailScreen(id: 1));
    await sees(t, 'Shop A');
    await tapText(t, 'Record payment');
    await enter(t, 'Amount', '1500');
    await tapButton(t, 'Save');
    await settle(t, ms: 1500);
    // the payments list is far below the 11-row schedule: scroll down like a user
    for (var i = 0; i < 10 && find.byIcon(Icons.delete_outline).evaluate().isEmpty; i++) {
      await t.drag(find.byType(Scrollable).first, const Offset(0, -700));
      await t.pump(const Duration(milliseconds: 300));
    }
    await settle(t, ms: 300);
    // delete the payment we just added
    final tile = find.ancestor(of: find.text('৳ 1,500'), matching: find.byType(ListTile)).first;
    await tap(t, find.descendant(of: tile, matching: find.byIcon(Icons.delete_outline)), 'delete payment');
    await settle(t, ms: 1500);
    expect(find.text('৳ 1,500'), findsNothing);
    final d = await t.runAsync(() => s.api.get('/investments/1'));
    expect((d['transactions'] as List).length, 3);

    // profit after principal to cover other transaction types in the chip row
    await tapText(t, 'Record payment');
    await tapText(t, 'Principal return');
    await enter(t, 'Amount', '2000');
    await tapButton(t, 'Save');
    await sees(t, 'Principal return');
    await tapText(t, 'Mark completed');
    await settle(t, ms: 2000); // let the last request finish before the test ends
  });

  testWidgets('group member: confirm contribution, comment, confirm payout, chat', (t) async {
    await signedIn(t, home: const GroupDetailScreen(id: 1));
    await sees(t, 'Project B');
    await sees(t, '20.00%');
    await tapText(t, 'Members & shares');
    await tapText(t, 'I sent my contribution');
    await waitFor(t, find.text('I sent my contribution'), seconds: 1); // let the request start
    for (var i = 0; i < 60 && find.text('I sent my contribution').evaluate().isNotEmpty; i++) {
      await settle(t, ms: 150); // the single-threaded dev server can take a few seconds
    }
    expect(find.text('I sent my contribution'), findsNothing);
    await tapText(t, 'Ledger');
    await sees(t, 'Profit');
    await tapText(t, 'Profit');
    await sees(t, 'Comments');
    await t.enterText(find.widgetWithText(TextField, 'Comment').last, 'Looks right to me');
    await tapIcon(t, Icons.send);
    await sees(t, 'Looks right to me');
    await tapText(t, 'Confirm payout received');
    await tapText(t, 'Chat', ms: 2400); // the tab slide needs a little more time than other taps
    await t.enterText(find.widgetWithText(TextField, 'Chat').last, 'Hello group');
    await tapIcon(t, Icons.send, ms: 1500);
    await sees(t, 'Hello group');
    await tapText(t, 'Polls');
    await sees(t, 'Polls');
    expect(find.text('New poll'), findsNothing, reason: 'members cannot create polls');
    await t.pageBack();
    await settle(t);
    await tapText(t, 'Report');
    await sees(t, 'Group ROI');
    await tapText(t, 'Documents');
    await tapText(t, 'Overview');
    await sees(t, 'Total pool');
  });

  testWidgets('group admin: record entry, reverse, poll, vote, close', (t) async {
    final s = await signedIn(t, phone: '01722222222', home: const GroupDetailScreen(id: 1));
    await tapText(t, 'Ledger');
    await settle(t, ms: 2500);
    await tapText(t, 'Record entry');
    await enter(t, 'Amount', '1000');
    await tapButton(t, 'Save');
    await settle(t, ms: 4000);
    await sees(t, '৳ 1,000');
    await tap(t, find.ancestor(of: find.text('৳ 1,000'), matching: find.byType(ListTile)), 'open new entry');
    await tapText(t, 'Reverse');
    final ledger = await t.runAsync(() => s.api.get('/groups/1/ledger'));
    expect((ledger['data'] as List).where((e) => e['reverses_id'] != null).length, 1);

    await tapText(t, 'Members & shares');
    await tap(t, find.text('Karim Hossain'), 'member row');
    await sees(t, 'Contribution');
    await tapText(t, 'Cancel');

    await tapText(t, 'Chat');
    await tapText(t, 'Polls');
    await tapText(t, 'New poll');
    await enter(t, 'Question', 'Reinvest the profit?');
    await tapText(t, 'Save');
    await sees(t, 'Reinvest the profit?');
    await tapText(t, 'Yes');
    await tapText(t, 'Close poll');
    await sees(t, 'closed');
  });

  testWidgets('create group', (t) async {
    final s = await signedIn(t, home: const GroupCreateScreen());
    await tapButton(t, 'Save'); // empty form must not crash or hang
    await enter(t, 'Title', 'Widget test group');
    await enter(t, 'Contribution (Admin)', '150000');
    await tapText(t, 'Pick a business');
    await tapText(t, 'Rahman Traders');
    await tapText(t, 'Fixed monthly amount');
    await enter(t, 'Amount', '5000');
    await tapText(t, 'Add member');
    await enter(t, 'Phone number', '01733333333');
    await enter(t, 'Contribution', '100000');
    await tapButton(t, 'Save', ms: 3000);
    await sees(t, 'Widget test group');
    await sees(t, 'Total pool');
    final g = await t.runAsync(() => s.api.get('/groups'));
    expect((g['data'] as List).any((e) => e['name'] == 'Widget test group'), true);
  });

  testWidgets('businesses: search, filter, add, review, dispute, claim', (t) async {
    final s = await signedIn(t, phone: '01722222222', home: const BusinessSearchScreen());
    await sees(t, 'Shop A');
    await t.enterText(find.byType(TextField).first, 'Nila');
    await t.testTextInput.receiveAction(TextInputAction.search);
    await settle(t);
    await sees(t, 'Nila Fabrics');
    expect(find.text('Shop A'), findsNothing);
    await tapText(t, 'Very high risk');
    await tapText(t, 'Very high risk');

    await tapIcon(t, Icons.add_business_outlined);
    await enter(t, 'Full name', 'Widget Test Shop');
    await tapButton(t, 'Save');
    final all = await t.runAsync(() => s.api.get('/businesses', query: {'q': 'Widget Test Shop'}));
    expect((all['data'] as List).length, 1);

    // profile of Nila Fabrics (id 3): has a seeded approved warning
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: s, child: const MaterialApp(home: BusinessProfileScreen(id: 3))));
    await settle(t, ms: 1800);
    noErr(t, 'profile');
    await sees(t, 'Nila Fabrics');
    await tapText(t, 'Dispute');
    await t.enterText(find.byType(TextField).last, 'The reviewer never invested here.');
    await tapText(t, 'Send');
    await sees(t, 'Saved');
    await tapText(t, 'Claim this profile');
    await tapText(t, 'Write a review');
    await tapText(t, 'Warning');
    await tap(t, find.byIcon(Icons.star_border).last, 'overall 5 stars');
    await t.enterText(find.widgetWithText(TextFormField, 'Comment').first, 'Did not pay for three months.');
    await tapButton(t, 'Submit', ms: 2000);
    final mine = await t.runAsync(() => s.api.get('/my/reviews'));
    expect((mine['data'] as List).length, 4); // 3 seeded + the new one
    await settle(t, ms: 2500); // let the screen's last request finish before the test ends
  });

  testWidgets('reports: filters, export menu', (t) async {
    await signedIn(t, home: const ReportsScreen());
    await sees(t, 'Total invested');
    await tapText(t, 'Individual');
    await tapText(t, 'Group');
    await tapText(t, 'All');
    await tap(t, find.byType(DropdownButton<int?>), 'fiscal year dropdown');
    await tap(t, find.textContaining('FY '), 'pick a fiscal year');
    await sees(t, 'Total invested');
    await tapIcon(t, Icons.ios_share);
    await tapText(t, 'Export Excel', ms: 1500);
  });

  testWidgets('shell: every tab, bell, notifications, profile, language, server dialog', (t) async {
    await signedIn(t);
    await sees(t, 'Upcoming payments');
    await tapText(t, 'Add investment');
    await t.pageBack();
    await settle(t);
    await tapText(t, 'Create group');
    await t.pageBack();
    await settle(t);
    await tapIcon(t, Icons.notifications_none);
    await sees(t, 'Notifications');
    await tapText(t, 'Mark all read');
    await t.pageBack();
    await settle(t);

    await tapNav(t, 'My Investments');
    await tapText(t, 'Group');
    await sees(t, 'Project B');
    await tapText(t, 'Project B');
    await t.pageBack();
    await settle(t);
    await tapText(t, 'Individual');
    await tapIcon(t, Icons.mail_outline);
    await sees(t, 'Group invitations');
    await t.pageBack();
    await settle(t);

    await tapNav(t, 'Businesses');
    await sees(t, 'Shop A');
    await tapNav(t, 'News');
    await sees(t, 'News and offers');
    await tapNav(t, 'Profile');
    await tapText(t, 'Reports');
    await sees(t, 'Total invested');
    await t.pageBack();
    await settle(t);
    await tapText(t, 'বাংলা');
    await sees(t, 'ভাষা');
    await tapText(t, 'EN');
    await sees(t, 'Language');
    await tapText(t, 'Server address');
    await tapText(t, 'Cancel');
    await tapText(t, 'My reviews');
    await t.pageBack();
    await settle(t);
    await tapText(t, 'Group invitations');
    await t.pageBack();
    await settle(t);
  });

  // The PHP the harness shells out to for steps that normally happen in the admin web panel.
  Future<void> artisan(WidgetTester t, String code) async {
    final r = await t.runAsync(() => Process.run(r'C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe', ['artisan', 'tinker', '--execute', code], workingDirectory: r'D:\InvestApp\backend'));
    expect(r!.exitCode, 0, reason: 'artisan failed: ${r.stdout}${r.stderr}');
  }

  testWidgets('business owner: sign up, confirm phone, claim, get approved, post, investor comments', (t) async {
    tall(t);
    SharedPreferences.setMockInitialValues({'baseUrl': base, 'lang': 'en'});
    final s = AppState();
    await t.runAsync(s.init);
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: s, child: const InvestorApp()));
    await settle(t);

    await tapText(t, 'New here? Create an account');
    await tapText(t, 'Business owner');
    await sees(t, 'Claim my business and post news and offers');
    final phone = '0177${DateTime.now().millisecondsSinceEpoch % 10000000}'.padRight(11, '0').substring(0, 11);
    await enter(t, 'Full name', 'Olive Owner');
    await enter(t, 'Phone number', phone);
    await enter(t, 'Password', 'secret12');
    await tapButton(t, 'Create account', ms: 3500);
    await sees(t, 'Confirm your phone');
    await tapText(t, 'Fill it in');
    await tapButton(t, 'Confirm', ms: 3500);
    expect(s.signedIn, true);
    expect(s.user?['role'], 'owner');

    // the owner's home: no investor tabs, and nothing yet
    await sees(t, 'You have no business yet');
    expect(find.descendant(of: find.byType(NavigationBar), matching: find.text('My Investments')), findsNothing);
    await tapText(t, 'Find and claim a business');
    await sees(t, 'Rahman Traders');
    await tapText(t, 'Rahman Traders');
    await sees(t, 'Claim sent');
    await sees(t, 'Waiting for admin approval');

    // not approved yet: the business page has no "New post" button
    await tapText(t, 'Rahman Traders');
    await sees(t, 'You can post as soon as an admin approves');
    expect(find.text('New post'), findsNothing);
    await t.pageBack();
    await settle(t);

    // an admin approves the claim in the web panel (covered by PHPUnit); here we make the same change directly
    await artisan(t, 'App\\Models\\Business::where("name","Rahman Traders")->update(["claim_status"=>"approved"]);');
    await tapText(t, 'Rahman Traders');
    await sees(t, 'Approved');
    await tapText(t, 'New post');
    await tapText(t, 'Offer');
    await enter(t, 'Title', 'Eid special: 10% extra');
    await enter(t, 'Details', 'Add capital before Friday and we add 10% to your profit share.');
    await tapButton(t, 'Publish', ms: 2500);
    await sees(t, 'Eid special: 10% extra');

    // an investor sees it in the News tab and comments
    await t.pumpWidget(const SizedBox()); // a new session: throw the owner's screens away, as signing out does
    final karim = await signedIn(t, phone: '01711111111');
    await tapNav(t, 'News');
    await sees(t, 'Eid special: 10% extra');
    await tapText(t, 'Offers');
    await sees(t, 'Eid special: 10% extra');
    expect(find.textContaining('New batch of 4,000 chicks'), findsNothing, reason: 'the offers filter hides news');
    await tapText(t, 'Eid special: 10% extra');
    await sees(t, 'No comments yet');
    await t.enterText(find.widgetWithText(TextField, 'Write a comment'), 'Is this open to existing investors?');
    await tap(t, find.byIcon(Icons.send), 'send comment', ms: 1800);
    await sees(t, 'Is this open to existing investors?');
    final feed = await t.runAsync(() => karim.api.get('/feed'));
    expect((feed['data'] as List).any((p) => (p as Map)['title'] == 'Eid special: 10% extra'), true);

    // the owner was told about the comment
    final owner = AppState();
    await t.runAsync(() async {
      await owner.init();
      await owner.login(phone, 'secret12');
    });
    final stats = await t.runAsync(() => owner.api.get('/my/businesses'));
    expect((stats['data'] as List).first['comments_count'], 1);
    final notes = await t.runAsync(() => owner.api.get('/notifications'));
    expect((notes['data'] as List).any((n) => (n as Map)['type'] == 'post_comment'), true);
  });

  testWidgets('investor news feed: filters, seeded post, comment, delete own comment', (t) async {
    await signedIn(t);
    await tapNav(t, 'News');
    await sees(t, 'Eid stock is in');
    await tapText(t, 'My businesses'); // businesses Karim has money in: Shop A, and Green Valley through his group
    await sees(t, 'Eid stock is in');
    await sees(t, 'New batch of 4,000 chicks');
    await tapText(t, 'Offers');
    await sees(t, 'Eid stock is in');
    expect(find.textContaining('New batch of 4,000 chicks'), findsNothing, reason: 'the offers filter hides news');
    await tap(t, find.textContaining('Eid stock is in'), 'the Eid offer post');
    await sees(t, 'Does the extra 5% apply');
    await sees(t, 'Owner'); // the shop owner's reply is marked
    await t.enterText(find.widgetWithText(TextField, 'Write a comment'), 'Thanks, I will top up.');
    await tap(t, find.byIcon(Icons.send), 'send comment', ms: 1800);
    await sees(t, 'Thanks, I will top up.');
    // the delete icon appears on comments I may remove; the newest one is mine
    await tap(t, find.byIcon(Icons.delete_outline).last, 'delete my comment');
    await tapText(t, 'Delete');
    await settle(t, ms: 1800);
    expect(find.text('Thanks, I will top up.'), findsNothing);
  });

  testWidgets('forgot password: code, new password, old one stops working', (t) async {
    tall(t);
    SharedPreferences.setMockInitialValues({'baseUrl': base, 'lang': 'en'});
    final setup = AppState();
    final phone = '0155${DateTime.now().millisecondsSinceEpoch % 10000000}'.padRight(11, '0').substring(0, 11);
    await t.runAsync(() async {
      await setup.init();
      final c = await setup.register('Reset Person', phone, 'oldpass1');
      await setup.verifyOtp(phone, c['dev_code'] as String);
      await setup.logout();
    });
    final s = AppState();
    await t.runAsync(s.init);
    await t.pumpWidget(ChangeNotifierProvider<AppState>.value(value: s, child: const InvestorApp()));
    await settle(t);
    await tapText(t, 'Forgot password?');
    await enter(t, 'Phone number', phone);
    await tapButton(t, 'Send code', ms: 2500);
    await sees(t, 'Testing mode');
    await tapText(t, 'Fill it in');
    await enter(t, 'New password', 'newpass1');
    await tapButton(t, 'Reset password', ms: 3000);
    await sees(t, 'Password changed');
    await enter(t, 'Phone number', phone);
    await enter(t, 'Password', 'oldpass1');
    await tapButton(t, 'Log in');
    await sees(t, 'incorrect');
    await enter(t, 'Password', 'newpass1');
    await tapButton(t, 'Log in', ms: 3500);
    expect(s.signedIn, true);
    await settle(t, ms: 3000); // let the dashboard finish loading before the test ends
  });
}
