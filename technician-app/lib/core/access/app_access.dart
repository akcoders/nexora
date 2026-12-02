/// Which sections of the app the signed-in user may open, taken from the
/// `app_access` map the server sends with the user. Older servers do not send
/// the map; every section then stays available.
class AppAccess {
  const AppAccess._(this._flags);

  factory AppAccess.of(Map<dynamic, dynamic>? user) {
    final raw = user?['app_access'];
    return AppAccess._(raw is Map ? Map<dynamic, dynamic>.from(raw) : null);
  }

  /// Every section available; used before a user is loaded.
  static const all = AppAccess._(null);

  final Map<dynamic, dynamic>? _flags;

  bool _allows(String key) {
    final flags = _flags;
    if (flags == null || !flags.containsKey(key)) return true;
    final value = flags[key];
    return value == true || value == 1 || value == '1' || value == 'true';
  }

  bool get serviceJobs => _allows('service_jobs');
  bool get complaints => _allows('complaints');
  bool get workflow => _allows('workflow');
  bool get hr => _allows('hr');
  bool get library => _allows('library');

  /// Attendance is open to every employee.
  bool get attendance => true;

  bool get anyWork => serviceJobs || complaints || workflow;

  /// Changes whenever a flag changes; handy as a widget key.
  String get signature => [
    serviceJobs,
    complaints,
    workflow,
    hr,
    library,
  ].map((flag) => flag ? '1' : '0').join();
}
