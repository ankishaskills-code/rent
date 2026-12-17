/// Build-time configuration. Pass with --dart-define, e.g.
///   flutter build apk --release --dart-define=API_BASE_URL=https://api.example.com
class AppConfig {
  /// Default targets the Android emulator's alias for the host machine.
  static const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');
  static const siteUrl = String.fromEnvironment('SITE_URL', defaultValue: 'https://rentmyghar.com');
  static const defaultCity = String.fromEnvironment('DEFAULT_CITY', defaultValue: 'lakhimpur-kheri');
  static const brand = 'RentMyGhar';
}

/// Home page sections (search takes several types at once): owners' homes and rooms, and PGs with hostels.
const homeTypes = 'home,flat,room';
const pgTypes = 'pg,hostel';
