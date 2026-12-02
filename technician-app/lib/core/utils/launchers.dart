import 'package:flutter/material.dart';
import 'package:url_launcher/url_launcher.dart';

import '../i18n/t.dart';
import '../widgets/ui.dart';

/// Opens [uri] in another app and tells the user when nothing can handle it,
/// instead of failing silently or throwing.
Future<bool> openExternal(
  BuildContext context,
  Uri uri, {
  String failure = 'No app is available to open this.',
}) async {
  var opened = false;
  try {
    opened = await launchUrl(uri, mode: LaunchMode.externalApplication);
  } catch (_) {
    opened = false;
  }
  if (!opened && context.mounted) {
    showAppSnack(context, context.tr(failure), tone: Tone.danger);
  }
  return opened;
}

/// Opens the phone dialler with [phone] filled in.
Future<void> dialPhone(BuildContext context, String? phone) async {
  final number = (phone ?? '').replaceAll(RegExp(r'[^0-9+]'), '');
  if (number.isEmpty) {
    showAppSnack(context, context.tr('No phone number is saved.'));
    return;
  }
  await openExternal(
    context,
    Uri(scheme: 'tel', path: number),
    failure: 'Unable to open the phone dialler.',
  );
}

double? _coordinate(dynamic value, double limit) {
  final number = value is num ? value.toDouble() : double.tryParse('$value');
  if (number == null || number.isNaN || number.abs() > limit) return null;
  return number;
}

/// Opens directions to a customer site. Saved coordinates are used when both
/// are valid; otherwise the address is searched.
Future<void> openMapLocation(
  BuildContext context, {
  dynamic latitude,
  dynamic longitude,
  String? address,
}) async {
  final lat = _coordinate(latitude, 90);
  final lng = _coordinate(longitude, 180);
  final hasPoint = lat != null && lng != null && !(lat == 0 && lng == 0);
  final place = (address ?? '').trim();
  if (!hasPoint && place.isEmpty) {
    showAppSnack(
      context,
      context.tr('No location or address is saved for this customer.'),
    );
    return;
  }
  await openExternal(
    context,
    Uri.https('www.google.com', '/maps/search/', {
      'api': '1',
      'query': hasPoint ? '$lat,$lng' : place,
    }),
    failure: 'Unable to open maps on this phone.',
  );
}
