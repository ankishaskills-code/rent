import "server-only";
import { apiGet, apiGetOrNull } from "./api";
import type { Amenity, Category, City, FurnishingItem, PhotoLabel, Locality } from "./types";

export const getCities = () => apiGet<{ data: City[] }>("cities", { revalidate: 600 }).then((r) => r.data);
export const getCity = async (slug: string) => (await getCities()).find((c) => c.slug === slug) ?? null;
export const getLocalities = (city: string) => apiGetOrNull<{ data: Locality[] }>(`cities/${city}/localities`, { revalidate: 600 }).then((r) => r?.data ?? []);
export const getCategories = () => apiGet<{ data: Category[] }>("categories", { revalidate: 600 }).then((r) => r.data);
export const getPhotoLabels = () => apiGetOrNull<{ data: { photo_labels?: PhotoLabel[] } }>("config", { revalidate: 600 }).then((r) => r?.data.photo_labels ?? []);
export const getFurnishingItems = () => apiGetOrNull<{ data: { furnishing_items?: FurnishingItem[] } }>("config", { revalidate: 600 }).then((r) => r?.data.furnishing_items ?? []);
export const getAmenities = () => apiGet<{ data: Amenity[] }>("amenities", { revalidate: 600 }).then((r) => r.data);

export async function categoryNames(): Promise<Record<string, string>> {
  const out: Record<string, string> = {};
  for (const g of await getCategories()) {
    out[g.slug] = g.name;
    for (const c of g.children ?? []) out[c.slug] = c.name;
  }
  return out;
}
