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

export async function categoryNames(): Promise<Record<string, { name: string; name_hi: string | null }>> {
  const out: Record<string, { name: string; name_hi: string | null }> = {};
  for (const g of await getCategories()) {
    out[g.slug] = { name: g.name, name_hi: g.name_hi };
    for (const c of g.children ?? []) out[c.slug] = { name: c.name, name_hi: c.name_hi };
  }
  return out;
}

/** Support contacts from public settings (admin → Settings). WhatsApp is digits with country code, e.g. 919839099630. */
export type SupportInfo = { whatsapp: string | null; email: string | null; phone: string | null };
/** Launch switch (admin setting): while paid plans are off everything is free and nothing is offered for sale. */
export const getPaidPlans = () =>
  apiGetOrNull<{ data: { settings?: Record<string, unknown> } }>("config", { revalidate: 600 }).then((r) => r?.data.settings?.paid_plans_enabled === true);

export const getSupport = () =>
  apiGetOrNull<{ data: { settings?: Record<string, unknown> } }>("config", { revalidate: 600 }).then((r): SupportInfo => {
    const s = r?.data.settings ?? {};
    const str = (v: unknown) => (typeof v === "string" && v.trim() ? v.trim() : null);
    const wa = str(s.support_whatsapp)?.replace(/\D/g, "") ?? null;
    return { whatsapp: wa && wa.length >= 10 ? wa : null, email: str(s.support_email), phone: str(s.support_phone) };
  });

/** wa.me link that opens WhatsApp with a ready message. */
export const whatsappLink = (number: string, text = "Hi RentMyGhar, I need help with ") => `https://wa.me/${number}?text=${encodeURIComponent(text)}`;
/** 919839099630 → +91 98390 99630 */
export const prettyPhone = (n: string) => (n.length === 12 && n.startsWith("91") ? `+91 ${n.slice(2, 7)} ${n.slice(7)}` : `+${n}`);
