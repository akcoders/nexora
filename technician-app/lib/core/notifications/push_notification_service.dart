import 'dart:async';

import 'package:flutter/foundation.dart';
import 'package:onesignal_flutter/onesignal_flutter.dart';

import '../config/app_info.dart';
import '../network/api_client.dart';

/// OneSignal push: links this device to the signed-in user, keeps the server's
/// device record in step with the OneSignal subscription, and hands tapped
/// notifications to the app shell.
class PushNotificationService {
  PushNotificationService(this.api);

  static const _appIdKey = 'onesignal_app_id';
  static const _retryEvery = Duration(seconds: 6);
  static const _maxRetries = 10;

  final ApiClient api;

  /// Increases whenever a push arrives or is opened, so the unread badge can refresh.
  final ValueNotifier<int> received = ValueNotifier<int>(0);

  String? _appId;
  bool _listening = false;
  Future<void>? _starting;
  String? _userId;
  String? _registered;
  String? _sending;
  Timer? _retry;
  int _retries = 0;
  void Function(Map<String, dynamic> data)? _onOpen;
  Map<String, dynamic>? _pendingOpen;

  bool get configured => _appId != null;

  /// Starts OneSignal. Safe to call repeatedly: it retries when the app id was
  /// not available earlier (offline start, or credentials saved later).
  Future<void> initialize() =>
      _starting ??= _initialize().whenComplete(() => _starting = null);

  Future<void> _initialize() async {
    if (_appId == null) {
      // The last known app id lets a tapped notification open the app offline.
      try {
        final cached = (await api.storage.read(key: _appIdKey))?.trim() ?? '';
        if (cached.isNotEmpty) await _start(cached);
      } catch (_) {}
    }
    try {
      final response = await api.dio.get('app-config');
      final data = response.data;
      final appId = data is Map
          ? (data['onesignal_app_id']?.toString().trim() ?? '')
          : '';
      if (appId.isEmpty) return;
      if (appId != _appId) await _start(appId);
      await api.storage.write(key: _appIdKey, value: appId);
    } catch (_) {
      // Offline or server unavailable; the next identify() tries again.
    }
  }

  Future<void> _start(String appId) async {
    await OneSignal.initialize(appId);
    _appId = appId;
    if (_listening) return;
    _listening = true;
    OneSignal.User.pushSubscription.addObserver((_) => _sync());
    OneSignal.Notifications.addPermissionObserver((_) => _sync());
    // Foreground pushes are shown by default; this only refreshes the badge.
    OneSignal.Notifications.addForegroundWillDisplayListener(
      (_) => received.value++,
    );
    OneSignal.Notifications.addClickListener((event) {
      received.value++;
      _open(Map<String, dynamic>.from(event.notification.additionalData ?? {}));
    });
  }

  /// Links this device to [userId]. With [askPermission] the user is taken to
  /// system settings when notifications were turned off earlier.
  Future<void> identify(dynamic userId, {bool askPermission = false}) async {
    if (userId == null) return;
    _userId = userId.toString();
    _registered = null;
    _retries = 0;
    try {
      await initialize();
      if (!configured) {
        _scheduleRetry();
        return;
      }
      await OneSignal.login(_userId!);
      unawaited(_ensurePermission(askPermission));
      await _sync();
    } catch (_) {}
    _scheduleRetry();
  }

  Future<void> _ensurePermission(bool askPermission) async {
    try {
      if (!OneSignal.Notifications.permission) {
        final granted = await OneSignal.Notifications.requestPermission(
          askPermission,
        );
        if (!granted) return;
      }
      if (OneSignal.User.pushSubscription.optedIn == false) {
        await OneSignal.User.pushSubscription.optIn();
      }
      await _sync();
    } catch (_) {}
  }

  /// Sends the OneSignal subscription to the server. The subscription id is
  /// usually not ready right after login, so this also runs from the
  /// subscription observer and a short retry timer.
  Future<void> _sync() async {
    final userId = _userId;
    if (!configured || userId == null) return;
    final subscription = OneSignal.User.pushSubscription;
    final id = subscription.id;
    if (id == null || id.isEmpty) return;
    final token = subscription.token;
    final optedIn = subscription.optedIn ?? false;
    final key = '$userId|$id|$token|$optedIn';
    if (key == _registered || key == _sending) return;
    _sending = key;
    try {
      await api.dio.post(
        'push/devices',
        data: {
          'subscription_id': id,
          'push_token': (token == null || token.isEmpty) ? null : token,
          'platform': defaultTargetPlatform == TargetPlatform.iOS
              ? 'ios'
              : 'android',
          'app_version': AppInfo.version,
          'opted_in': optedIn,
        },
      );
      if (_userId == userId) _registered = key;
    } catch (_) {
      // Retried by the timer or the next subscription change.
    } finally {
      if (_sending == key) _sending = null;
    }
  }

  void _scheduleRetry() {
    _retry?.cancel();
    _retry = Timer.periodic(_retryEvery, (timer) async {
      if (_userId == null || _retries >= _maxRetries) {
        timer.cancel();
        return;
      }
      _retries++;
      if (!configured) {
        await initialize();
        if (configured && _userId != null) {
          try {
            await OneSignal.login(_userId!);
            unawaited(_ensurePermission(false));
          } catch (_) {}
        }
      }
      await _sync();
      final subscription = configured ? OneSignal.User.pushSubscription : null;
      if (_registered != null && (subscription?.token ?? '').isNotEmpty) {
        timer.cancel();
      }
    });
  }

  /// Removes this device from the user. Call while the API token is still valid.
  Future<void> logout() async {
    _retry?.cancel();
    final hadUser = _userId != null;
    _userId = null;
    _registered = null;
    _pendingOpen = null;
    if (!configured) return;
    try {
      final id = OneSignal.User.pushSubscription.id;
      if (hadUser && id != null && id.isNotEmpty) {
        await api.dio.post(
          'push/devices/remove',
          data: {'subscription_id': id},
        );
      }
    } catch (_) {}
    try {
      await OneSignal.logout();
    } catch (_) {}
  }

  /// The app shell registers here to open the screen for a tapped notification.
  /// A notification tapped before the shell existed is delivered right away.
  void attach(void Function(Map<String, dynamic> data) onOpen) {
    _onOpen = onOpen;
    final pending = _pendingOpen;
    _pendingOpen = null;
    if (pending != null) onOpen(pending);
  }

  void detach() => _onOpen = null;

  void _open(Map<String, dynamic> data) {
    final handler = _onOpen;
    if (handler == null) {
      _pendingOpen = data;
    } else {
      handler(data);
    }
  }
}
