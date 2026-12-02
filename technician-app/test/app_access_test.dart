import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:nexora_technician/core/access/app_access.dart';
import 'package:nexora_technician/core/i18n/app_language.dart';
import 'package:nexora_technician/core/network/api_client.dart';
import 'package:nexora_technician/features/home/app_drawer.dart';
import 'package:provider/provider.dart';

void main() {
  test('a user without an app_access map keeps every section', () {
    final access = AppAccess.of(const {'name': 'Ravi'});
    expect(access.serviceJobs && access.complaints && access.workflow, isTrue);
    expect(access.hr && access.library && access.attendance, isTrue);
  });

  test('attendance stays open when every other section is switched off', () {
    final access = AppAccess.of(const {
      'app_access': {
        'service_jobs': false,
        'complaints': false,
        'workflow': false,
        'attendance': false,
        'hr': false,
        'library': false,
      },
    });
    expect(access.attendance, isTrue);
    expect(access.anyWork, isFalse);
  });

  testWidgets('side menu hides sections an office boy cannot open', (
    tester,
  ) async {
    tester.view.physicalSize = const Size(1080, 2400);
    tester.view.devicePixelRatio = 2.5;
    addTearDown(tester.view.reset);
    const storage = FlutterSecureStorage();

    await tester.pumpWidget(
      ChangeNotifierProvider(
        create: (_) => AppLanguageController(ApiClient(storage), storage),
        child: MaterialApp(
          home: Scaffold(
            body: AppDrawer(
              user: const {
                'name': 'Suresh',
                'designation': 'Office Assistant',
                'app_access': {
                  'service_jobs': false,
                  'complaints': false,
                  'workflow': true,
                  'attendance': true,
                  'hr': false,
                  'library': false,
                },
              },
              selected: MenuDestination.dashboard,
              unreadCount: 0,
              languageName: 'English',
              onSelect: (_) {},
            ),
          ),
        ),
      ),
    );

    expect(find.text('Internal workflow'), findsOneWidget);
    expect(find.text('My attendance'), findsOneWidget);
    expect(find.text('Service jobs'), findsNothing);
    expect(find.text('Complaint visits'), findsNothing);
    expect(find.text('How-to library'), findsNothing);
    expect(find.text('Salary slips'), findsNothing);
  });
}
