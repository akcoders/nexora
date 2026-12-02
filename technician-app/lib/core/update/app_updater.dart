import 'dart:io';

import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:permission_handler/permission_handler.dart';

import '../config/app_info.dart';
import '../i18n/t.dart';
import '../network/api_client.dart';
import '../theme/app_theme.dart';

/// A newer Android build published from the admin settings.
class AppUpdate {
  const AppUpdate({
    required this.version,
    required this.build,
    required this.url,
    required this.mandatory,
    required this.size,
    this.notes,
  });

  final String version;
  final int build;
  final String url;
  final bool mandatory;
  final int size;
  final String? notes;

  /// Reads `android_update` from the app-config response. Returns null when
  /// nothing is published, the entry is incomplete or it is not newer than
  /// [installedBuild].
  static AppUpdate? fromConfig(dynamic config, {required int installedBuild}) {
    final raw = config is Map ? config['android_update'] : null;
    if (raw is! Map) return null;
    final build = int.tryParse('${raw['build']}') ?? 0;
    final url = raw['url']?.toString() ?? '';
    if (build <= installedBuild || !url.startsWith('http')) return null;
    final notes = raw['notes']?.toString().trim();
    return AppUpdate(
      version: raw['version']?.toString() ?? '',
      build: build,
      url: url,
      mandatory: raw['mandatory'] == true || raw['mandatory'] == 1,
      size: int.tryParse('${raw['size']}') ?? 0,
      notes: notes == null || notes.isEmpty ? null : notes,
    );
  }
}

/// Checks the server for a newer build when the app opens or returns to the
/// foreground, and walks the user through download and install.
class AppUpdater {
  AppUpdater(this.api, this.navigatorKey);

  final ApiClient api;
  final GlobalKey<NavigatorState> navigatorKey;

  bool _dialogOpen = false;
  int? _skippedBuild;
  DateTime? _lastCheck;

  Future<void> check() async {
    if (kIsWeb || !Platform.isAndroid || _dialogOpen) return;
    // Returning from the installer or a permission screen fires "resumed" a
    // few times in a row; one check a minute is plenty.
    final now = DateTime.now();
    if (_lastCheck != null && now.difference(_lastCheck!).inSeconds < 60) {
      return;
    }
    _lastCheck = now;

    AppUpdate? update;
    try {
      final response = await api.dio.get('app-config');
      update = AppUpdate.fromConfig(
        response.data,
        installedBuild: AppInfo.build,
      );
    } catch (_) {
      return; // Offline or server busy: try again next time the app opens.
    }
    if (update == null) return;
    if (!update.mandatory && _skippedBuild == update.build) return;

    final context = navigatorKey.currentContext;
    if (context == null || !context.mounted) return;
    _dialogOpen = true;
    final skipped = await showDialog<bool>(
      context: context,
      barrierDismissible: false,
      builder: (_) => _UpdateDialog(update: update!, dio: api.dio),
    );
    _dialogOpen = false;
    if (skipped == true) _skippedBuild = update.build;
  }
}

enum _Stage { prompt, downloading, ready, failed }

class _UpdateDialog extends StatefulWidget {
  const _UpdateDialog({required this.update, required this.dio});

  final AppUpdate update;
  final Dio dio;

  @override
  State<_UpdateDialog> createState() => _UpdateDialogState();
}

class _UpdateDialogState extends State<_UpdateDialog> {
  _Stage stage = _Stage.prompt;
  double? progress;
  int received = 0;
  int total = 0;
  String? message;
  String? filePath;
  CancelToken? cancelToken;

  @override
  void dispose() {
    cancelToken?.cancel();
    super.dispose();
  }

  String _mb(int bytes) => (bytes / 1048576).toStringAsFixed(1);

  Future<void> _download() async {
    setState(() {
      stage = _Stage.downloading;
      progress = null;
      received = 0;
      total = widget.update.size;
      message = null;
    });
    try {
      final directory = await getTemporaryDirectory();
      final file = File(
        '${directory.path}/nexora-update-${widget.update.build}.apk',
      );
      // Clear earlier downloads so the cache never fills up with old builds.
      await for (final entry in directory.list()) {
        if (entry is File &&
            entry.path.contains('nexora-update-') &&
            entry.path.endsWith('.apk')) {
          await entry.delete();
        }
      }
      cancelToken = CancelToken();
      await widget.dio.download(
        widget.update.url,
        file.path,
        cancelToken: cancelToken,
        deleteOnError: true,
        options: Options(
          receiveTimeout: const Duration(minutes: 15),
          headers: {'Accept': '*/*'},
        ),
        onReceiveProgress: (count, length) {
          if (!mounted) return;
          final size = length > 0 ? length : widget.update.size;
          setState(() {
            received = count;
            total = size;
            progress = size > 0 ? (count / size).clamp(0.0, 1.0) : null;
          });
        },
      );
      // A zip archive starts with "PK"; anything else is an error page.
      final header = await file.openRead(0, 2).first;
      if (header.length < 2 || header[0] != 0x50 || header[1] != 0x4B) {
        await file.delete();
        throw const FormatException('not an apk');
      }
      if (!mounted) return;
      setState(() {
        filePath = file.path;
        stage = _Stage.ready;
        progress = 1;
      });
      await _install();
    } catch (error) {
      if (!mounted) return;
      if (error is DioException && CancelToken.isCancel(error)) return;
      setState(() {
        stage = _Stage.failed;
        message =
            'The download did not finish. Check your internet connection and try again.';
      });
    }
  }

  Future<void> _install() async {
    final path = filePath;
    if (path == null) return;
    // Android asks once to allow this app to install updates.
    final permission = await Permission.requestInstallPackages.request();
    if (!mounted) return;
    if (!permission.isGranted) {
      setState(
        () => message =
            'Allow "Install unknown apps" for Nexora, then tap Install.',
      );
      return;
    }
    final result = await OpenFilex.open(
      path,
      type: 'application/vnd.android.package-archive',
    );
    if (!mounted) return;
    setState(
      () => message = result.type == ResultType.done
          ? 'Tap Install on the Android screen. The app reopens on the new version.'
          : 'The installer could not be opened. Tap Install to try again.',
    );
  }

  @override
  Widget build(BuildContext context) {
    final update = widget.update;
    final busy = stage == _Stage.downloading;
    return PopScope(
      canPop: false,
      child: AlertDialog(
        icon: const Icon(
          LucideIcons.cloudDownload,
          color: AppColors.primary,
          size: 34,
        ),
        title: T(busy ? 'Downloading update' : 'Update available'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                'Nexora ${update.version}  ·  ${_mb(update.size)} MB',
                style: const TextStyle(fontWeight: FontWeight.w700),
              ),
              const SizedBox(height: 4),
              Text(
                'Installed: ${AppInfo.version}',
                style: const TextStyle(color: AppColors.muted, fontSize: 12),
              ),
              if (stage == _Stage.prompt) ...[
                const SizedBox(height: 12),
                T(
                  update.mandatory
                      ? 'This update is required to keep using the app.'
                      : 'A new version of the app is ready to install.',
                ),
                if (update.notes != null) ...[
                  const SizedBox(height: 10),
                  const T(
                    'What is new',
                    style: TextStyle(fontWeight: FontWeight.w700, fontSize: 13),
                  ),
                  const SizedBox(height: 4),
                  Text(update.notes!, style: const TextStyle(fontSize: 13)),
                ],
              ],
              if (stage != _Stage.prompt) ...[
                const SizedBox(height: 16),
                ClipRRect(
                  borderRadius: BorderRadius.circular(6),
                  child: LinearProgressIndicator(
                    value: stage == _Stage.failed ? 0 : progress,
                    minHeight: 8,
                    backgroundColor: AppColors.primary.withValues(alpha: .12),
                  ),
                ),
                const SizedBox(height: 8),
                Row(
                  mainAxisAlignment: MainAxisAlignment.spaceBetween,
                  children: [
                    Text(
                      progress == null
                          ? '…'
                          : '${(progress! * 100).toStringAsFixed(0)}%',
                      style: const TextStyle(fontWeight: FontWeight.w700),
                    ),
                    Text(
                      total > 0
                          ? '${_mb(received)} / ${_mb(total)} MB'
                          : '${_mb(received)} MB',
                      style: const TextStyle(
                        color: AppColors.muted,
                        fontSize: 12,
                      ),
                    ),
                  ],
                ),
              ],
              if (message != null) ...[
                const SizedBox(height: 12),
                T(
                  message!,
                  style: TextStyle(
                    fontSize: 13,
                    color: stage == _Stage.failed
                        ? AppColors.danger
                        : AppColors.ink,
                  ),
                ),
              ],
            ],
          ),
        ),
        actions: [
          if (!update.mandatory && !busy)
            TextButton(
              onPressed: () => Navigator.pop(context, true),
              child: const T('Later'),
            ),
          if (busy && !update.mandatory)
            TextButton(
              onPressed: () {
                cancelToken?.cancel();
                Navigator.pop(context, true);
              },
              child: const T('Cancel'),
            ),
          if (stage == _Stage.prompt)
            FilledButton.icon(
              onPressed: _download,
              icon: const Icon(LucideIcons.download, size: 18),
              label: const T('Update'),
            ),
          if (stage == _Stage.failed)
            FilledButton.icon(
              onPressed: _download,
              icon: const Icon(LucideIcons.rotateCw, size: 18),
              label: const T('Try again'),
            ),
          if (stage == _Stage.ready)
            FilledButton.icon(
              onPressed: _install,
              icon: const Icon(LucideIcons.packageCheck, size: 18),
              label: const T('Install'),
            ),
        ],
      ),
    );
  }
}
