class AppInfo {
  const AppInfo._();

  /// Keep in sync with `version` in pubspec.yaml.
  static const String version = '1.6.1';

  /// Build number, the part after `+` in pubspec.yaml. The server offers an
  /// update when it has a higher build than this.
  static const int build = 10;
  static const String name = 'Nexora Field Service';
}
