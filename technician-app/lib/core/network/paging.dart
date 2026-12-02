import 'package:dio/dio.dart';

/// Loads every page of a Laravel paginated list. The lists in this app are
/// short, but the server pages them 20 at a time; reading only the first page
/// silently hid older records.
Future<List<dynamic>> fetchAllPages(
  Dio dio,
  String path, {
  Map<String, dynamic>? query,
  int maxPages = 15,
}) async {
  final items = <dynamic>[];
  for (var page = 1; page <= maxPages; page++) {
    final response = await dio.get(
      path,
      queryParameters: {...?query, if (page > 1) 'page': page},
    );
    final data = response.data;
    if (data is! Map) break;
    items.addAll(List<dynamic>.from(data['data'] ?? const []));
    final last = (data['last_page'] as num?)?.toInt() ?? 1;
    if (page >= last) break;
  }
  return items;
}
