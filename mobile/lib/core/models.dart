int? _i(dynamic v) => v == null ? null : (v is int ? v : int.tryParse('$v'));
double? _d(dynamic v) => v == null ? null : (v is num ? v.toDouble() : double.tryParse('$v'));
String? _s(dynamic v) => v?.toString();
Map<String, dynamic> _m(dynamic v) => v is Map ? Map<String, dynamic>.from(v) : <String, dynamic>{};
List<Map<String, dynamic>> _l(dynamic v) => v is List ? v.map((e) => _m(e)).toList() : <Map<String, dynamic>>[];

class Media {
  Media(this.thumb, this.medium, this.large, {this.label, this.labelHi});
  final String? thumb, medium, large;
  /// What the photo shows, e.g. "Bedroom 1" (null if the owner didn't say).
  final String? label, labelHi;
  factory Media.from(dynamic j, {String? label, String? labelHi}) {
    final m = _m(j);
    return Media(_s(m['thumb']), _s(m['medium']), _s(m['large']), label: label, labelHi: labelHi);
  }
}

/// A choice for "What's in this photo?" (from /config photo_labels).
class PhotoLabelDef {
  PhotoLabelDef.from(Map<String, dynamic> j) : key = j['key'] as String, name = j['name'] as String, nameHi = _s(j['name_hi']);
  final String key, name;
  final String? nameHi;
}

class PropertyCard {
  PropertyCard.from(Map<String, dynamic> j)
      : id = j['id'] as String,
        title = j['title'] as String,
        urlPath = j['url_path'] as String,
        categoryName = _m(j['category'])['name'] as String,
        categoryNameHi = _s(_m(j['category'])['name_hi']),
        localityHi = _s(_m(j['locality'])['name_hi']),
        cityHi = _s(_m(j['city'])['name_hi']),
        categoryGroup = _m(j['category'])['group'] as String,
        locality = _m(j['locality'])['name'] as String,
        city = _m(j['city'])['name'] as String,
        forSale = j['purpose'] == 'sale',
        rent = _i(j['rent']) ?? 0,
        deposit = _i(j['deposit']) ?? 0,
        advanceMonths = _i(j['advance_months']) ?? 0,
        maintenance = _i(j['maintenance']) ?? 0,
        furnishing = _s(j['furnishing']),
        bedrooms = _i(j['bedrooms']),
        genderPref = j['gender_pref'] as String? ?? 'any',
        tenantPref = j['tenant_pref'] as String? ?? 'any',
        foodAvailable = j['food_available'] == true,
        bedsTotal = _i(_m(j['beds'])['total']),
        bedsAvailable = _i(_m(j['beds'])['available']),
        thumbnail = j['thumbnail'] == null ? null : Media.from(j['thumbnail']),
        photosCount = _i(j['photos_count']),
        featured = _m(j['badges'])['featured'] == true,
        premium = _m(j['badges'])['premium'] == true,
        verifiedOwner = _m(j['badges'])['verified_owner'] == true,
        lat = _d(_m(j['approx_location'])['lat']),
        lng = _d(_m(j['approx_location'])['lng']);

  final String id, title, urlPath, categoryName, categoryGroup, locality, city, genderPref, tenantPref;
  /// Hindi names (null when not filled in; fall back to English).
  final String? categoryNameHi, localityHi, cityHi;
  final int rent, deposit, maintenance;
  /// Months of rent paid in advance at move-in (0 = none). Separate from the refundable deposit.
  final int advanceMonths;
  final String? furnishing;
  final int? bedrooms, bedsTotal, bedsAvailable, photosCount;
  final bool foodAvailable, featured, premium, verifiedOwner;
  /// For sale (property dealers): [rent] is then the total asking price.
  final bool forSale;
  final Media? thumbnail;
  final double? lat, lng;
  bool get isPg => bedsTotal != null;
}

class Room {
  Room.from(Map<String, dynamic> j)
      : id = _i(j['id'])!,
        label = j['label'] as String,
        sharing = _i(j['sharing']) ?? 1,
        rentPerBed = _i(j['rent_per_bed']) ?? 0,
        foodCharges = _i(j['food_charges']) ?? 0,
        ac = j['ac'] == true,
        attachedBathroom = j['attached_bathroom'] == true,
        availableBeds = _i(j['available_beds']) ?? 0,
        totalBeds = _i(j['total_beds']),
        occupiedBeds = _i(j['occupied_beds']),
        totalRooms = _i(j['total_rooms']);
  final int id, sharing, rentPerBed, foodCharges, availableBeds;
  final int? totalBeds, occupiedBeds, totalRooms;
  final String label;
  final bool ac, attachedBathroom;
}

class PropertyDetail extends PropertyCard {
  PropertyDetail.from(super.j, Map<String, dynamic> meta)
      : description = _s(j['description']),
        rules = _s(j['rules']),
        floor = _i(j['floor']),
        totalFloors = _i(j['total_floors']),
        bathrooms = _i(j['bathrooms']),
        areaSqft = _i(j['area_sqft']),
        parking = _s(j['parking']),
        waterSupply = _s(j['water_supply']),
        powerBackup = j['power_backup'] == true,
        contactPref = j['contact_pref'] as String? ?? 'chat',
        availableFrom = _s(j['available_from']),
        rooms = _l(j['rooms']).map(Room.from).toList(),
        furnishingItems = _l(j['furnishing_items']).map(FurnishingEntry.from).toList(),
        furnishingOther = _s(j['furnishing_other']),
        amenities = _l(j['amenities']).map((a) => a['name'] as String).toList(),
        amenitiesHi = _l(j['amenities']).map((a) => (a['name_hi'] ?? a['name']) as String).toList(),
        images = _l(j['media']).where((m) => m['type'] == 'image').map((m) => Media.from(m['urls'], label: _s(m['label']), labelHi: _s(m['label_hi']))).toList(),
        ownerName = _m(j['owner'])['business_name'] as String? ?? _m(j['owner'])['display_name'] as String? ?? 'Owner',
        ownerVerified = _m(j['owner'])['verified'] == true,
        ownerType = _s(_m(j['owner'])['type']),
        verificationNote = _s(j['verification_note']) ?? '',
        isSaved = meta['is_saved'] == true,
        isOwn = meta['is_own'] == true,
        isPublic = meta['is_public'] != false,
        similar = _l(meta['similar']).map(PropertyCard.from).toList(),
        super.from();

  final String? description, rules, parking, waterSupply, availableFrom, ownerType;
  final int? floor, totalFloors, bathrooms, areaSqft;
  final bool powerBackup, ownerVerified, isSaved, isOwn, isPublic;
  final String contactPref, ownerName, verificationNote;
  final List<Room> rooms;
  final List<FurnishingEntry> furnishingItems;
  final String? furnishingOther;
  final List<String> amenities, amenitiesHi;
  final List<Media> images;
  final List<PropertyCard> similar;
}

class Me {
  Me.from(Map<String, dynamic> j)
      : id = _i(j['id'])!,
        name = _s(j['name']),
        phone = j['phone'] as String,
        email = _s(j['email']),
        roles = (j['roles'] as List? ?? []).map((e) => '$e').toList(),
        lookingForRoommate = j['looking_for_roommate'] == true,
        seekerTypes = (j['seeker_types'] as List?)?.map((e) => '$e').toList(),
        needsTenantRegistration = j['needs_tenant_registration'] == true,
        profileHidden = j['profile_hidden'] == true,
        verificationStatus = _s(_m(j['owner_profile'])['verification_status']);
  final int id;
  final String? name, email, verificationStatus;
  final String phone;
  final List<String> roles;
  /// Signed up as "looking for a roommate" (or made a roommate profile): shown as Roommate instead of Tenant.
  final bool lookingForRoommate;
  /// ['roommate'], ['tenant'] or both — from the server (null on an older server).
  final List<String>? seekerTypes;
  /// Signed up only for a roommate: asked "also register as a tenant?" before contacting an owner.
  final bool needsTenantRegistration;
  /// "Hide my profile": listings and roommate profile are off the site; nothing is deleted.
  final bool profileHidden;
  bool get isOwner => roles.any((r) => const ['owner', 'pg_owner', 'agent'].contains(r));
  bool get isAdmin => roles.any((r) => r == 'admin' || r == 'super_admin');

  /// Roles in plain words, e.g. "Super admin, Owner".
  String get rolesLabel => rolesText(false);
  String rolesText(bool hi) => roles
      .expand((r) => r != 'tenant' ? [r] : (seekerTypes ?? [lookingForRoommate ? 'roommate' : 'tenant']))
      .map((r) => (hi
              ? const {'tenant': 'किरायेदार', 'roommate': 'रूममेट', 'owner': 'मालिक', 'pg_owner': 'पीजी मालिक', 'agent': 'प्रॉपर्टी डीलर', 'admin': 'एडमिन', 'super_admin': 'सुपर एडमिन'}
              : const {'tenant': 'Tenant', 'roommate': 'Roommate', 'owner': 'Owner', 'pg_owner': 'PG owner', 'agent': 'Property dealer', 'admin': 'Admin', 'super_admin': 'Super admin'})[r] ??
          r)
      .join(', ');
}

class Locality {
  Locality.from(Map<String, dynamic> j)
      : id = _i(j['id'])!,
        name = j['name'] as String,
        nameHi = _s(j['name_hi']),
        slug = j['slug'] as String,
        popular = j['is_popular'] == true;
  final int id;
  final String name, slug;
  final String? nameHi;
  final bool popular;
}

class Category {
  Category.from(Map<String, dynamic> j)
      : id = _i(j['id'])!,
        group = j['group'] as String,
        name = j['name'] as String,
        nameHi = _s(j['name_hi']),
        slug = j['slug'] as String,
        required = (_m(j['field_schema'])['required'] as List? ?? []).map((e) => '$e').toSet(),
        hidden = (_m(j['field_schema'])['hidden'] as List? ?? []).map((e) => '$e').toSet(),
        hasRooms = _m(j['field_schema'])['has_rooms'] == true,
        sale = _m(j['field_schema'])['sale'] == true,
        children = _l(j['children']).map(Category.from).toList();
  /// Home, flat and room shown as one choice ("Home / flat / room"): to an owner they are the same thing.
  /// The real types stay as its children, so the listing still gets an exact type (2 BHK, single room…).
  Category.merged(List<Category> parts)
      : id = 0,
        group = homesGroup,
        name = 'Home / flat / room',
        nameHi = 'घर / फ़्लैट / कमरा',
        slug = homesGroup,
        required = const {},
        hidden = const {},
        hasRooms = false,
        sale = false,
        children = [for (final p in parts) ...p.children];
  static const homesGroup = 'homes';
  static const homeGroups = ['home', 'flat', 'room'];

  /// The type list as owners see it: home, flat and room joined into one.
  static List<Category> forOwners(List<Category> raw) {
    final parts = raw.where((g) => homeGroups.contains(g.slug)).toList();
    if (parts.length < 2) return raw;
    final at = raw.indexOf(parts.first);
    final rest = raw.where((g) => !homeGroups.contains(g.slug)).toList();
    return [...rest.take(at), Category.merged(parts), ...rest.skip(at)];
  }

  final int id;
  final String group, name, slug;
  final String? nameHi;
  final Set<String> required, hidden;
  final bool hasRooms;
  /// Property / Plot types: can be for sale or for rent.
  final bool sale;
  final List<Category> children;
}

/// An item an owner can tick for a semi / fully furnished listing (from /config).
class FurnishingItemDef {
  FurnishingItemDef.from(Map<String, dynamic> j) : key = j['key'] as String, name = j['name'] as String, nameHi = _s(j['name_hi']), countable = j['countable'] == true;
  final String key, name;
  final String? nameHi;
  final bool countable;
}

/// "Bed × 2" on a listing.
class FurnishingEntry {
  FurnishingEntry.from(Map<String, dynamic> j) : name = j['name'] as String, nameHi = _s(j['name_hi']), count = _i(j['count']) ?? 1;
  final String name;
  final String? nameHi;
  final int count;
  String get label => labelIn(false);
  String labelIn(bool hi) {
    final n = hi && nameHi != null ? nameHi! : name;
    return count > 1 ? '$n × $count' : n;
  }
}

class Amenity {
  Amenity.from(Map<String, dynamic> j)
      : id = _i(j['id'])!, name = j['name'] as String, nameHi = _s(j['name_hi']), slug = j['slug'] as String, furnishingKey = j['furnishing_key'] as String?;
  final int id;
  final String name, slug;
  final String? nameHi;
  /// Furniture covered by the furnishing checklist (hidden from amenities for furnished listings).
  final String? furnishingKey;
}
