import 'package:flutter_test/flutter_test.dart';
import 'package:nexora_technician/core/update/app_updater.dart';

void main() {
  Map<String, dynamic> config(Map<String, dynamic>? update) => {
    'app_name': 'Nexora',
    'android_update': update,
  };

  test('a higher server build is offered with its details', () {
    final update = AppUpdate.fromConfig(
      config({
        'version': '1.7.0',
        'build': 9,
        'url': 'https://example.test/api/v1/app/download?build=9',
        'mandatory': true,
        'size': 68000000,
        'notes': ' Faster sync ',
      }),
      installedBuild: 8,
    );

    expect(update, isNotNull);
    expect(update!.version, '1.7.0');
    expect(update.build, 9);
    expect(update.mandatory, isTrue);
    expect(update.notes, 'Faster sync');
  });

  test('the same or an older build is not offered', () {
    for (final build in [8, 7, '8']) {
      expect(
        AppUpdate.fromConfig(
          config({
            'version': '1.6.1',
            'build': build,
            'url': 'https://x.test/a',
          }),
          installedBuild: 8,
        ),
        isNull,
      );
    }
  });

  test('missing or incomplete release data is ignored', () {
    expect(AppUpdate.fromConfig(config(null), installedBuild: 8), isNull);
    expect(AppUpdate.fromConfig({'app_name': 'x'}, installedBuild: 8), isNull);
    expect(AppUpdate.fromConfig('oops', installedBuild: 8), isNull);
    expect(
      AppUpdate.fromConfig(
        config({'version': '2.0.0', 'build': 20, 'url': ''}),
        installedBuild: 8,
      ),
      isNull,
    );
  });
}
