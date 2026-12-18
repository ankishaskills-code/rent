export type MediaUrls = { thumb?: string; medium?: string; large?: string; video?: string };

export type PropertyCard = {
  id: string;
  title: string;
  url_path: string;
  category: { name: string; slug: string; group: string };
  locality: { name: string; name_hi: string | null; slug: string };
  city: { name: string; slug: string };
  /** sale: "rent" is the total asking price (property dealers' plots, land, shops). */
  purpose?: "rent" | "sale";
  rent: number;
  deposit: number;
  /** Months of rent paid in advance at move-in (0 = none). Separate from the refundable deposit. */
  advance_months?: number;
  maintenance: number;
  furnishing: "unfurnished" | "semi" | "full" | null;
  bedrooms: number | null;
  bathrooms: number | null;
  area_sqft: number | null;
  gender_pref: "male" | "female" | "any";
  tenant_pref: "family" | "bachelor" | "any";
  food_available: boolean;
  available_from: string | null;
  beds: { total: number; available: number; status: "available" | "full" } | null;
  thumbnail: MediaUrls | null;
  photos_count: number | null;
  approx_location: { lat: number; lng: number } | null;
  badges: { featured: boolean; premium: boolean; verified_owner: boolean };
  published_at: string | null;
  updated_at: string;
};

export type Room = {
  id: number; label: string; sharing: number; rent_per_bed: number; food_charges: number;
  ac: boolean; attached_bathroom: boolean; available_beds: number; status: "available" | "full";
};

export type PropertyDetail = PropertyCard & {
  description: string | null;
  rules: string | null;
  floor: number | null;
  total_floors: number | null;
  parking: string | null;
  water_supply: string | null;
  power_backup: boolean;
  electricity_included: boolean;
  contact_pref: "chat" | "call" | "whatsapp" | "all";
  rooms: Room[] | null;
  furnishing_items?: { key: string; name: string; name_hi: string; count: number }[];
  furnishing_other?: string | null;
  amenities: { name: string; name_hi: string | null; slug: string; icon: string | null; group: string }[];
  media: { id: number; type: "image" | "video"; urls: MediaUrls; width: number | null; height: number | null; room_type?: string | null; label?: string | null; label_hi?: string | null }[];
  owner: { display_name: string; type: string | null; business_name: string | null; verified: boolean; member_since: string | null };
  verification_note: string;
  expires_at: string | null;
};

export type Paginated<T> = {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number; [k: string]: unknown };
};

export type City = { id: number; name: string; name_hi: string | null; slug: string; lat: number | null; lng: number | null; is_launched: boolean };
export type Locality = { id: number; city_id: number; name: string; name_hi: string | null; slug: string; is_popular: boolean };
export type Category = { id: number; group: string; name: string; name_hi: string | null; slug: string; icon: string | null; children?: Category[]; field_schema?: { required?: string[]; hidden?: string[]; has_rooms?: boolean; sale?: boolean } };
export type Amenity = {
  id: number; name: string; name_hi: string | null; slug: string; icon: string | null; group: string;
  /** Furniture covered by the furnishing checklist (hidden from amenities for furnished listings). */
  furnishing_key?: string | null;
};
export type Plan = { code: string; name: string; scope: string; description: string | null; price: number; duration_days: number; max_active_listings: number | null; max_photos: number; allow_video: boolean; features: string[] | null; contact_credits?: number | null };

export type Me = {
  id: number; name: string | null; phone: string; email: string | null; avatar_url: string | null; locale: string;
  status: string; profile_hidden?: boolean; has_password: boolean; roles: string[]; permissions?: string[];
  owner_profile: { type: string; business_name: string | null; verification_status: string; gstin: string | null; rera_number: string | null; about: string | null } | null;
  tenant_profile: { gender: string | null; occupation: string | null; occupation_type: string | null; preferred_city_id: number | null } | null;
};

/** Item an owner can tick for a semi / fully furnished listing (from /config). */
export type FurnishingItem = { key: string; name: string; name_hi: string; countable: boolean };
/** What a listing photo shows ("bedroom", "kitchen"…). */
export type PhotoLabel = { key: string; name: string; name_hi: string };
