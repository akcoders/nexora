import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/i18n/t.dart';

/// Password input with a show / hide toggle.
class PasswordField extends StatefulWidget {
  const PasswordField({
    super.key,
    required this.controller,
    required this.label,
    this.validator,
    this.textInputAction = TextInputAction.next,
    this.onSubmitted,
    this.newPassword = false,
  });

  final TextEditingController controller;
  final String label;
  final FormFieldValidator<String>? validator;
  final TextInputAction textInputAction;
  final VoidCallback? onSubmitted;
  final bool newPassword;

  @override
  State<PasswordField> createState() => _PasswordFieldState();
}

class _PasswordFieldState extends State<PasswordField> {
  bool obscure = true;

  @override
  Widget build(BuildContext context) => TextFormField(
    controller: widget.controller,
    obscureText: obscure,
    textInputAction: widget.textInputAction,
    autofillHints: [
      widget.newPassword ? AutofillHints.newPassword : AutofillHints.password,
    ],
    onFieldSubmitted: (_) => widget.onSubmitted?.call(),
    validator: widget.validator,
    decoration: InputDecoration(
      labelText: context.tr(widget.label),
      prefixIcon: const Icon(LucideIcons.lock, size: 19),
      suffixIcon: IconButton(
        tooltip: obscure ? 'Show password' : 'Hide password',
        onPressed: () => setState(() => obscure = !obscure),
        icon: Icon(obscure ? LucideIcons.eye : LucideIcons.eyeOff, size: 19),
      ),
    ),
  );
}

/// Shared rule for a new password; the server applies the final policy.
String? validateNewPassword(BuildContext context, String? value) =>
    (value?.length ?? 0) >= 8
    ? null
    : context.tr('Password must have at least 8 characters');
