/// Build-time configuration. Pass with --dart-define, e.g.
///   flutter build apk --release --dart-define=API_BASE_URL=https://api.example.com
class AppConfig {
  /// Default targets the Android emulator's alias for the host machine.
  static const apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000');
  static const siteUrl = String.fromEnvironment('SITE_URL', defaultValue: 'https://rentmyghar.com');
  static const defaultCity = String.fromEnvironment('DEFAULT_CITY', defaultValue: 'lakhimpur-kheri');
  static const brand = 'RentMyGhar';
}

/// The home page's "Property" section: whole houses, flats and co-living together (search takes several types).
const propertyTypes = 'home,flat,coliving';
