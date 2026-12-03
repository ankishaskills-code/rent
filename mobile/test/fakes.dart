import 'dart:convert';

import 'package:http/http.dart' as http;
import 'package:http/testing.dart';

/// Records requests and answers from a route table: "METHOD path" → (status, json).
class FakeBackend {
  final requests = <http.Request>[];
  final routes = <String, (int, Object?) Function(http.Request)>{};

  void on(String key, (int, Object?) Function(http.Request) h) => routes[key] = h;

  MockClient get client => MockClient((req) async {
        requests.add(req);
        final path = req.url.path.replaceFirst('/api/v1/', '');
        final h = routes['${req.method} $path'] ?? routes[path];
        if (h == null) return http.Response(jsonEncode({'message': 'Not found'}), 404);
        final (status, body) = h(req);
        return http.Response.bytes(utf8.encode(jsonEncode(body)), status, headers: {'content-type': 'application/json'});
      });
}

Map<String, dynamic> card({String id = '01aaaaaaaaaaaaaaaaaaaaaaaa', String title = '2 BHK flat in Kashi Nagar', int rent = 850000, Map? beds}) => {
      'id': id, 'title': title, 'url_path': '/lakhimpur-kheri/property/x-$id',
      'category': {'name': '2 BHK', 'slug': '2-bhk', 'group': 'home'}, 'locality': {'name': 'Kashi Nagar', 'name_hi': null, 'slug': 'kashi-nagar'},
      'city': {'name': 'Lakhimpur Kheri', 'slug': 'lakhimpur-kheri'}, 'rent': rent, 'deposit': 1700000, 'maintenance': 0, 'furnishing': 'semi',
      'bedrooms': 2, 'bathrooms': 1, 'area_sqft': null, 'gender_pref': 'any', 'tenant_pref': 'family', 'food_available': false, 'available_from': null,
      'beds': beds, 'thumbnail': null, 'photos_count': 3, 'approx_location': {'lat': 27.948, 'lng': 80.782},
      'badges': {'featured': true, 'premium': true, 'verified_owner': true}, 'published_at': null, 'updated_at': '2026-12-01T10:00:00Z',
    };

Map<String, dynamic> page(List items, {int total = 1}) => {'data': items, 'meta': {'current_page': 1, 'last_page': 1, 'total': total, 'per_page': 12}};
