import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:provider/provider.dart';

import 'core/i18n/app_language.dart';
import 'core/network/api_client.dart';
import 'core/notifications/push_notification_service.dart';
import 'core/theme/app_theme.dart';
import 'core/update/app_updater.dart';
import 'features/auth/auth_controller.dart';
import 'features/auth/change_password_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/home/app_shell.dart';
import 'features/splash/splash_screen.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  const storage = FlutterSecureStorage();
  final api = ApiClient(storage);
  final push = PushNotificationService(api);
  final language = AppLanguageController(api, storage);
  // Push setup needs the network, so it never delays the first frame.
  unawaited(push.initialize());
  await language.restore();
  runApp(NexoraApp(storage: storage, api: api, push: push, language: language));
}

class NexoraApp extends StatefulWidget {
  const NexoraApp({
    super.key,
    required this.storage,
    required this.api,
    required this.push,
    required this.language,
  });

  final FlutterSecureStorage storage;
  final ApiClient api;
  final PushNotificationService push;
  final AppLanguageController language;

  @override
  State<NexoraApp> createState() => _NexoraAppState();
}

class _NexoraAppState extends State<NexoraApp> with WidgetsBindingObserver {
  final navigatorKey = GlobalKey<NavigatorState>();
  late final AppUpdater updater = AppUpdater(widget.api, navigatorKey);

  FlutterSecureStorage get storage => widget.storage;
  ApiClient get api => widget.api;
  PushNotificationService get push => widget.push;
  AppLanguageController get language => widget.language;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    // After the splash screen has handed over to login or home.
    Future<void>.delayed(const Duration(seconds: 3), updater.check);
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) updater.check();
  }

  @override
  Widget build(BuildContext context) {
    return MultiProvider(
      providers: [
        Provider<FlutterSecureStorage>.value(value: storage),
        Provider<ApiClient>.value(value: api),
        Provider<PushNotificationService>.value(value: push),
        ChangeNotifierProvider<AppLanguageController>.value(value: language),
        ChangeNotifierProvider(
          create: (_) => AuthController(api, storage, push, language),
        ),
      ],
      child: MaterialApp(
        title: 'Nexora',
        navigatorKey: navigatorKey,
        debugShowCheckedModeBanner: false,
        theme: AppTheme.light,
        restorationScopeId: 'nexora',
        home: const SplashScreen(),
        routes: {
          '/login': (_) => const LoginScreen(),
          '/home': (_) => const HomeGate(),
        },
      ),
    );
  }
}

/// Shows the app, or the password change step while the user still has the
/// default password.
class HomeGate extends StatelessWidget {
  const HomeGate({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.watch<AuthController>();
    // Signed out: the login screen is on its way; do not start the app shell.
    if (!auth.authenticated) return const Scaffold(body: SizedBox.shrink());
    return auth.mustChangePassword
        ? const ChangePasswordScreen(forced: true)
        : const AppShell();
  }
}
