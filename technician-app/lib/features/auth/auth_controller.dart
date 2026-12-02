import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';

import '../../core/access/app_access.dart';
import '../../core/i18n/app_language.dart';
import '../../core/network/api_client.dart';
import '../../core/notifications/push_notification_service.dart';
import '../../core/widgets/ui.dart';

class AuthController extends ChangeNotifier {
  AuthController(this.api, this.storage, this.push, [this.language]);

  final ApiClient api;
  final FlutterSecureStorage storage;
  final PushNotificationService push;
  final AppLanguageController? language;
  bool loading = false;
  bool authenticated = false;
  Map<String, dynamic>? user;

  /// Sections of the app this user may open.
  AppAccess get access => AppAccess.of(user);

  /// True while the user still has the default password HR issued.
  bool get mustChangePassword {
    final value = user?['must_change_password'];
    return value == true || value == 1 || value == '1';
  }

  void _setUser(dynamic data) {
    user = Map<String, dynamic>.from(data as Map);
    authenticated = true;
    language?.syncFromUser(user);
  }

  Future<void> restore() async {
    final token = await storage.read(key: 'auth_token');
    if (token == null) return;
    try {
      final response = await api.dio.get('auth/me');
      _setUser(response.data['user']);
      // Not awaited: push setup must never hold up the splash screen.
      push.identify(user?['id']);
    } on DioException catch (error) {
      // Only an expired or revoked token signs the user out; a network error
      // on the splash screen should not.
      final status = error.response?.statusCode;
      if (status == 401 || status == 403) {
        await storage.delete(key: 'auth_token');
      }
    } catch (_) {
      await storage.delete(key: 'auth_token');
    }
    notifyListeners();
  }

  /// Reloads the signed-in user, for example after a role change.
  Future<void> refreshUser() async {
    if (!authenticated) return;
    try {
      final response = await api.dio.get('auth/me');
      _setUser(response.data['user']);
      notifyListeners();
    } catch (_) {}
  }

  Future<String?> login(String email, String password) async {
    loading = true;
    notifyListeners();
    try {
      final response = await api.dio.post(
        'auth/login',
        data: {'email': email, 'password': password},
      );
      await storage.write(key: 'auth_token', value: response.data['token']);
      _setUser(response.data['user']);
      push.identify(user?['id'], askPermission: true);
      return null;
    } on DioException catch (error) {
      return apiErrorMessage(
        error,
        'Unable to sign in. Check your connection and try again.',
      );
    } catch (_) {
      return 'Unable to sign in. Please try again.';
    } finally {
      loading = false;
      notifyListeners();
    }
  }

  /// Returns null on success, otherwise the message to show.
  Future<String?> changePassword(String current, String next) async {
    try {
      final response = await api.dio.post(
        'auth/change-password',
        data: {
          'current_password': current,
          'password': next,
          'password_confirmation': next,
        },
      );
      final data = response.data;
      if (data is Map && data['user'] is Map) {
        _setUser(data['user']);
      } else {
        user = {...?user, 'must_change_password': false};
      }
      user?['must_change_password'] = false;
      notifyListeners();
      return null;
    } on DioException catch (error) {
      return apiErrorMessage(error, 'Unable to change the password.');
    } catch (_) {
      return 'Unable to change the password.';
    }
  }

  Future<void> logout() async {
    // The device is unlinked first, while the API token is still valid.
    await push.logout();
    try {
      await api.dio.post('auth/logout');
    } catch (_) {}
    await storage.delete(key: 'auth_token');
    await language?.clear();
    authenticated = false;
    user = null;
    notifyListeners();
  }
}
