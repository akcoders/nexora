import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:provider/provider.dart';

import '../../core/i18n/t.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/ui.dart';
import 'auth_controller.dart';
import 'password_field.dart';
import 'sign_out.dart';

/// Lets the signed-in user set a new password. With [forced] it is the first
/// screen after signing in with the default password, and signing out is the
/// only other way to leave it.
class ChangePasswordScreen extends StatefulWidget {
  const ChangePasswordScreen({super.key, this.forced = false});

  final bool forced;

  @override
  State<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends State<ChangePasswordScreen> {
  final form = GlobalKey<FormState>();
  final current = TextEditingController();
  final password = TextEditingController();
  final confirmation = TextEditingController();
  bool busy = false;
  String? error;

  @override
  void dispose() {
    current.dispose();
    password.dispose();
    confirmation.dispose();
    super.dispose();
  }

  Future<void> submit() async {
    FocusScope.of(context).unfocus();
    if (!form.currentState!.validate()) return;
    setState(() {
      busy = true;
      error = null;
    });
    final forced = widget.forced;
    final message = await context.read<AuthController>().changePassword(
      current.text,
      password.text,
    );
    if (!mounted) return;
    if (message != null) {
      setState(() {
        busy = false;
        error = message;
      });
      return;
    }
    showAppSnack(context, context.tr('Password changed.'), tone: Tone.success);
    // When forced, the home gate swaps this screen for the app by itself.
    if (!forced) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) => PopScope(
    canPop: !widget.forced,
    child: Scaffold(
      appBar: AppBar(
        automaticallyImplyLeading: !widget.forced,
        title: T(widget.forced ? 'Set a new password' : 'Change password'),
        actions: [
          if (widget.forced)
            TextButton.icon(
              onPressed: busy ? null : () => confirmAndSignOut(context),
              icon: const Icon(LucideIcons.logOut, size: 17),
              label: const T('Sign out'),
            ),
          const SizedBox(width: 4),
        ],
      ),
      body: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
        children: [
          Card(
            child: Padding(
              padding: const EdgeInsets.fromLTRB(18, 20, 18, 18),
              child: Form(
                key: form,
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.stretch,
                  children: [
                    if (widget.forced) ...[
                      const NoticeBox(
                        'You signed in with the default password. Choose your own password to continue.',
                        tone: Tone.warning,
                        icon: LucideIcons.shieldAlert,
                      ),
                      const SizedBox(height: 16),
                    ],
                    if (error != null) ...[
                      NoticeBox(error!),
                      const SizedBox(height: 14),
                    ],
                    PasswordField(
                      controller: current,
                      label: 'Current password',
                      validator: (value) => (value ?? '').isEmpty
                          ? context.tr('Enter your current password')
                          : null,
                    ),
                    const SizedBox(height: 14),
                    PasswordField(
                      controller: password,
                      label: 'New password',
                      newPassword: true,
                      validator: (value) =>
                          validateNewPassword(context, value) ??
                          (value == current.text
                              ? context.tr(
                                  'Choose a password different from the current one',
                                )
                              : null),
                    ),
                    const SizedBox(height: 14),
                    PasswordField(
                      controller: confirmation,
                      label: 'Confirm new password',
                      newPassword: true,
                      textInputAction: TextInputAction.done,
                      onSubmitted: () => busy ? null : submit(),
                      validator: (value) => value == password.text
                          ? null
                          : context.tr('Passwords do not match'),
                    ),
                    const SizedBox(height: 8),
                    const T(
                      'Use at least 8 characters. Do not share your password with anyone.',
                      style: TextStyle(color: AppColors.muted, fontSize: 12.5),
                    ),
                    const SizedBox(height: 18),
                    BusyButton(
                      label: 'Save new password',
                      busyLabel: 'Saving…',
                      icon: LucideIcons.check,
                      busy: busy,
                      onPressed: submit,
                    ),
                  ],
                ),
              ),
            ),
          ),
        ],
      ),
    ),
  );
}
