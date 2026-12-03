/** SEO path segments → API filters. Only pages with real inventory are indexed (see SEO_MIN_LISTINGS). */
export type Segment = { title: string; h1: (city: string, where?: string) => string; filters: Record<string, string> };

export const SEGMENTS: Record<string, Segment> = {
  "property-for-rent": { title: "Property for rent", h1: (c, w) => `Property for rent in ${w ?? c}`, filters: {} },
  "homes-for-rent": { title: "Homes for rent", h1: (c, w) => `Houses & homes for rent in ${w ?? c}`, filters: { category: "home" } },
  "flats-for-rent": { title: "Flats for rent", h1: (c, w) => `Flats for rent in ${w ?? c}`, filters: { category: "flat" } },
  "rooms-for-rent": { title: "Rooms for rent", h1: (c, w) => `Rooms for rent in ${w ?? c}`, filters: { category: "room" } },
  pg: { title: "PG", h1: (c, w) => `PG accommodation in ${w ?? c}`, filters: { category: "pg" } },
  "pg-for-boys": { title: "PG for boys", h1: (c, w) => `PG for boys in ${w ?? c}`, filters: { category: "boys-pg" } },
  "pg-for-girls": { title: "PG for girls", h1: (c, w) => `PG for girls in ${w ?? c}`, filters: { category: "girls-pg" } },
  hostels: { title: "Hostels", h1: (c, w) => `Hostels in ${w ?? c}`, filters: { category: "hostel" } },
  "boys-hostel": { title: "Boys hostel", h1: (c, w) => `Boys hostels in ${w ?? c}`, filters: { category: "boys-hostel" } },
  "girls-hostel": { title: "Girls hostel", h1: (c, w) => `Girls hostels in ${w ?? c}`, filters: { category: "girls-hostel" } },
  coliving: { title: "Co-living", h1: (c, w) => `Co-living spaces in ${w ?? c}`, filters: { category: "coliving" } },
  "rooms-with-roommates": { title: "Rooms with roommates", h1: (c, w) => `Rooms shared by roommates in ${w ?? c}`, filters: { category: "roommate" } },
};

/** Sub-category slugs (e.g. "2-bhk", "boys-pg") are also valid path segments. */
export function segmentFor(slug: string, categoryNames: Record<string, string>): Segment | null {
  if (SEGMENTS[slug]) return SEGMENTS[slug];
  const name = categoryNames[slug];
  if (!name) return null;
  return { title: name, h1: (c, w) => `${name} for rent in ${w ?? c}`, filters: { category: slug } };
}
