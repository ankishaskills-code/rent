import type { MediaUrls } from "./types";

export type OwnerProperty = {
  id: string; url_path: string; status: string; rejection_reason: string | null;
  category_id: number; category: { id: number; name: string; slug: string; group: string; sale?: boolean }; purpose?: "rent" | "sale";
  locality_id: number; locality: { id: number; name: string; slug: string; approved: boolean }; city: { id: number; name: string; slug: string };
  title: string; description: string | null; address: string | null; lat: number | null; lng: number | null;
  rent: number | null; deposit: number | null; advance_months?: number; maintenance: number | null; available_from: string | null;
  furnishing: string | null; bedrooms: number | null; bathrooms: number | null; floor: number | null; total_floors: number | null; area_sqft: number | null;
  parking: string | null; water_supply: string | null; power_backup: boolean; electricity_included: boolean;
  gender_pref: string; tenant_pref: string; food_available: boolean; rules: string | null; contact_pref: string;
  amenity_ids: number[];
  furnishing_items?: Record<string, number>;
  furnishing_other?: string | null;
  media: { id: number; type: string; status: string; is_thumbnail: boolean; sort: number; urls: MediaUrls | null; room_type?: string | null; caption?: string | null }[];
  limits: { max_photos: number; allow_video: boolean };
  beds_total: number | null; beds_available: number | null; is_premium: boolean; is_featured: boolean;
  flags: { possible_duplicate: boolean }; stats: { views: number; saves: number; enquiries: number };
  submitted_at: string | null; published_at: string | null; expires_at: string | null; updated_at: string;
};
