import type { Named } from "./tx-shared";

/** SEO path segments → API filters. Only pages with real inventory are indexed (see SEO_MIN_LISTINGS). */
export type Segment = {
  title: string; titleHi: string;
  h1: (city: string, where?: string) => string;
  /** Hindi heading for the visible page (SEO metadata stays English). */
  h1Hi: (where: string) => string;
  filters: Record<string, string>;
};

const seg = (title: string, titleHi: string, en: string, hi: string, filters: Record<string, string>): Segment =>
  ({ title, titleHi, h1: (c, w) => `${en} ${w ?? c}`, h1Hi: (w) => `${w} में ${hi}`, filters });

export const SEGMENTS: Record<string, Segment> = {
  "property-for-rent": seg("Property for rent", "किराये पर प्रॉपर्टी", "Property for rent in", "किराये पर प्रॉपर्टी", {}),
  // Home page sections: owners' homes & rooms, PGs & hostels, dealers' property & plots (sale or rent).
  "homes-and-rooms": seg("Homes & rooms for rent", "किराये के घर / कमरे", "Homes & rooms for rent in", "किराये के घर और कमरे", { category: "home,flat,room" }),
  "pg-and-hostels": seg("PGs & hostels", "पीजी / हॉस्टल", "PGs & hostels in", "पीजी और हॉस्टल", { category: "pg,hostel" }),
  "property-and-plots": seg("Property & plots", "प्रॉपर्टी / प्लॉट", "Property & plots in", "प्रॉपर्टी और प्लॉट", { category: "property" }),
  "property-for-sale": seg("Property for sale", "बिकाऊ प्रॉपर्टी", "Property & plots for sale in", "बिकाऊ प्रॉपर्टी और प्लॉट", { category: "property", purpose: "sale" }),
  "homes-for-rent": seg("Homes for rent", "किराये पर मकान", "Houses & homes for rent in", "किराये पर मकान", { category: "home" }),
  "flats-for-rent": seg("Flats for rent", "किराये पर फ़्लैट", "Flats for rent in", "किराये पर फ़्लैट", { category: "flat" }),
  "rooms-for-rent": seg("Rooms for rent", "किराये पर कमरे", "Rooms for rent in", "किराये पर कमरे", { category: "room" }),
  pg: seg("PG", "पीजी", "PG accommodation in", "पीजी", { category: "pg" }),
  "pg-for-boys": seg("PG for boys", "लड़कों का पीजी", "PG for boys in", "लड़कों का पीजी", { category: "boys-pg" }),
  "pg-for-girls": seg("PG for girls", "लड़कियों का पीजी", "PG for girls in", "लड़कियों का पीजी", { category: "girls-pg" }),
  hostels: seg("Hostels", "हॉस्टल", "Hostels in", "हॉस्टल", { category: "hostel" }),
  "boys-hostel": seg("Boys hostel", "लड़कों का हॉस्टल", "Boys hostels in", "लड़कों का हॉस्टल", { category: "boys-hostel" }),
  "girls-hostel": seg("Girls hostel", "लड़कियों का हॉस्टल", "Girls hostels in", "लड़कियों का हॉस्टल", { category: "girls-hostel" }),
  "rooms-with-roommates": seg("Rooms with roommates", "रूममेट के साथ कमरे", "Rooms shared by roommates in", "रूममेट के साथ साझा कमरे", { category: "roommate" }),
};

/** Sub-category slugs (e.g. "2-bhk", "boys-pg") are also valid path segments. */
export function segmentFor(slug: string, categoryNames: Record<string, Named>): Segment | null {
  if (SEGMENTS[slug]) return SEGMENTS[slug];
  const c = categoryNames[slug];
  if (!c) return null;
  const hi = c.name_hi || c.name;
  return { title: c.name, titleHi: hi, h1: (city, w) => `${c.name} for rent in ${w ?? city}`, h1Hi: (w) => `${w} में किराये पर ${hi}`, filters: { category: slug } };
}
