/** Money from the API is in paise. */
export function inr(paise: number | null | undefined, opts: { compact?: boolean } = {}): string {
  if (paise === null || paise === undefined) return "—";
  const rupees = paise / 100;
  if (opts.compact && rupees >= 100000) return `₹${(rupees / 100000).toFixed(rupees % 100000 === 0 ? 0 : 1)}L`;
  return "₹" + rupees.toLocaleString("en-IN", { maximumFractionDigits: 0 });
}

export function dateIN(iso: string | null | undefined, withTime = false): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString("en-IN", {
    day: "numeric", month: "short", year: "numeric", timeZone: "Asia/Kolkata",
    ...(withTime ? { hour: "numeric", minute: "2-digit" } : {}),
  });
}

export function relativeTime(iso: string | null | undefined): string {
  if (!iso) return "";
  const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 60) return "just now";
  if (s < 3600) return `${Math.floor(s / 60)} min ago`;
  if (s < 86400) return `${Math.floor(s / 3600)} h ago`;
  if (s < 86400 * 30) return `${Math.floor(s / 86400)} d ago`;
  return dateIN(iso);
}

export const FURNISHING: Record<string, string> = { unfurnished: "Unfurnished", semi: "Semi-furnished", full: "Fully furnished" };
export const GENDER: Record<string, string> = { male: "Boys / Men", female: "Girls / Women", any: "Anyone" };
export const TENANT: Record<string, string> = { family: "Family", bachelor: "Bachelors", any: "Family & bachelors" };

export function propertyFacts(p: { bedrooms: number | null; furnishing: string | null; category: { group: string; name: string }; beds?: { available: number } | null; gender_pref: string; area_sqft?: number | null }): string[] {
  const out: string[] = [];
  if (p.bedrooms) out.push(`${p.bedrooms} BHK`);
  else out.push(p.category.name);
  if (p.beds) out.push(p.beds.available > 0 ? `${p.beds.available} bed${p.beds.available > 1 ? "s" : ""} free` : "Full");
  if (p.furnishing) out.push(FURNISHING[p.furnishing]);
  if (p.area_sqft) out.push(`${p.area_sqft} sq ft`);
  if (p.gender_pref !== "any") out.push(p.gender_pref === "male" ? "Boys" : "Girls");
  return out;
}

/** "1 month" / "2 months" */
export const monthsLabel = (n: number) => `${n} month${n === 1 ? "" : "s"}`;

/** Short money terms for cards: "1 month advance · Deposit ₹18,000", or null when neither is asked. */
export function moveInTerms(p: { deposit: number; advance_months?: number }): string | null {
  const parts: string[] = [];
  if (p.advance_months) parts.push(`${monthsLabel(p.advance_months)} advance`);
  if (p.deposit > 0) parts.push(`Deposit ${inr(p.deposit)}`);
  return parts.length ? parts.join(" · ") : null;
}
