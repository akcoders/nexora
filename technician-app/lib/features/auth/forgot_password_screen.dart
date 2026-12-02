import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:provider/provider.dart';

import '../../core/i18n/t.dart';
import '../../core/network/api_client.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/ui.dart';
import 'password_field.dart';

/// Resets a forgotten password with a one-time code emailed to the work email.
/// Pops with `true` once the password has been changed.
class ForgotPasswordScreen extends StatefulWidget {
  const ForgotPasswordScreen({super.key, this.initialEmail = ''});

  final String initialEmail;

  @override
  State<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends State<ForgotPasswordScreen> {
  final emailForm = GlobalKey<FormState>();
  final resetForm = GlobalKey<FormState>();
  late final email = TextEditingController(text: widget.initialEmail);
  final otp = TextEditingController();
  final password = TextEditingController();
  final confirmation = TextEditingController();
  bool codeSent = false;
  bool busy = false;
  String? error;
  String? notice;

  @override
  void dispose() {
    email.dispose();
    otp.dispose();
    password.dispose();
    confirmation.dispose();
    super.dispose();
  }

  String _message(DioException exception, String fallback) =>
      exception.response?.statusCode == 429
      ? 'Too many attempts. Please wait a minute and try again.'
      : apiErrorMessage(exception, fallback);

  Future<void> sendCode() async {
    FocusScope.of(context).unfocus();
    if (!emailForm.currentState!.validate()) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final response = await context.read<ApiClient>().dio.post(
        'auth/forgot-password',
        data: {'email': email.text.trim().toLowerCase()},
      );
      if (!mounted) return;
      final data = response.data;
      setState(() {
        codeSent = true;
        notice = data is Map && data['message'] != null
            ? data['message'].toString()
            : 'If this email is registered, a 6-digit code has been sent to it.';
      });
    } on DioException catch (exception) {
      if (mounted) {
        setState(() => error = _message(exception, 'Unable to send the code.'));
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  Future<void> resetPassword() async {
    FocusScope.of(context).unfocus();
    if (!resetForm.currentState!.validate()) return;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      await context.read<ApiClient>().dio.post(
        'auth/reset-password',
        data: {
          'email': email.text.trim().toLowerCase(),
          'otp': otp.text.trim(),
          'password': password.text,
          'password_confirmation': confirmation.text,
        },
      );
      if (mounted) Navigator.pop(context, true);
    } on DioException catch (exception) {
      if (mounted) {
        setState(
          () => error = _message(exception, 'Unable to reset the password.'),
        );
      }
    } finally {
      if (mounted) setState(() => busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const T('Reset password')),
    body: ListView(
      padding: const EdgeInsets.fromLTRB(16, 16, 16, 28),
      children: [
        Card(
          child: Padding(
            padding: const EdgeInsets.fromLTRB(18, 20, 18, 18),
            child: codeSent ? _resetStep(context) : _emailStep(context),
          ),
        ),
      ],
    ),
  );

  Widget _heading(IconData icon, String title, String text) => Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      IconTile(icon, tone: Tone.primary, size: 44),
      const SizedBox(height: 14),
      T(
        title,
        style: const TextStyle(
          fontSize: 18,
          fontWeight: FontWeight.w700,
          color: AppColors.heading,
        ),
      ),
      const SizedBox(height: 4),
      T(
        text,
        style: const TextStyle(
          color: AppColors.muted,
          fontSize: 13,
          height: 1.45,
        ),
      ),
      const SizedBox(height: 18),
    ],
  );

  Widget _emailStep(BuildContext context) => Form(
    key: emailForm,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _heading(
          LucideIcons.keyRound,
          'Forgot your password?',
          'Enter your work email. We will send a 6-digit code to it.',
        ),
        if (error != null) ...[NoticeBox(error!), const SizedBox(height: 14)],
        TextFormField(
          controller: email,
          keyboardType: TextInputType.emailAddress,
          textInputAction: TextInputAction.done,
          autofillHints: const [AutofillHints.email],
          onFieldSubmitted: (_) => busy ? null : sendCode(),
          decoration: InputDecoration(
            labelText: context.tr('Work email'),
            prefixIcon: const Icon(LucideIcons.mail, size: 19),
          ),
          validator: (value) => value != null && value.trim().contains('@')
              ? null
              : context.tr('Enter a valid email'),
        ),
        const SizedBox(height: 18),
        BusyButton(
          label: 'Send code',
          busyLabel: 'Sending…',
          icon: LucideIcons.send,
          busy: busy,
          onPressed: sendCode,
        ),
      ],
    ),
  );

  Widget _resetStep(BuildContext context) => Form(
    key: resetForm,
    child: Column(
      crossAxisAlignment: CrossAxisAlignment.stretch,
      children: [
        _heading(
          LucideIcons.shieldCheck,
          'Enter the code',
          'Type the 6-digit code from the email and choose a new password.',
        ),
        if (error != null) ...[NoticeBox(error!), const SizedBox(height: 14)],
        if (error == null && notice != null) ...[
          NoticeBox(notice!, tone: Tone.info, icon: LucideIcons.mailCheck),
          const SizedBox(height: 14),
        ],
        TextFormField(
          controller: otp,
          keyboardType: TextInputType.number,
          textInputAction: TextInputAction.next,
          autofillHints: const [AutofillHints.oneTimeCode],
          maxLength: 6,
          inputFormatters: [FilteringTextInputFormatter.digitsOnly],
          style: const TextStyle(
            fontSize: 20,
            letterSpacing: 8,
            fontWeight: FontWeight.w700,
          ),
          decoration: InputDecoration(
            labelText: context.tr('6-digit code'),
            counterText: '',
            prefixIcon: const Icon(LucideIcons.hash, size: 19),
          ),
          validator: (value) => (value?.trim().length ?? 0) == 6
              ? null
              : context.tr('Enter the 6-digit code'),
        ),
        const SizedBox(height: 14),
        PasswordField(
          controller: password,
          label: 'New password',
          newPassword: true,
          validator: (value) => validateNewPassword(context, value),
        ),
        const SizedBox(height: 14),
        PasswordField(
          controller: confirmation,
          label: 'Confirm new password',
          newPassword: true,
          textInputAction: TextInputAction.done,
          onSubmitted: () => busy ? null : resetPassword(),
          validator: (value) => value == password.text
              ? null
              : context.tr('Passwords do not match'),
        ),
        const SizedBox(height: 18),
        BusyButton(
          label: 'Reset password',
          busyLabel: 'Saving…',
          icon: LucideIcons.check,
          busy: busy,
          onPressed: resetPassword,
        ),
        const SizedBox(height: 6),
        Row(
          mainAxisAlignment: MainAxisAlignment.spaceBetween,
          children: [
            TextButton(
              onPressed: busy
                  ? null
                  : () => setState(() {
                      codeSent = false;
                      error = null;
                      otp.clear();
                    }),
              child: const T('Change email'),
            ),
            TextButton(
              onPressed: busy ? null : sendCode,
              child: const T('Resend code'),
            ),
          ],
        ),
      ],
    ),
  );
}
