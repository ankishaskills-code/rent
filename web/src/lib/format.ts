/** Money from the API is in paise. */
export function inr(paise: number | null | undefined, opts: { compact?: boolean } = {}): string {
  if (paise === null || paise === undefined) return "—";
  const rupees = paise / 100;
  if (opts.compact && rupees >= 100000) return `₹${(rupees / 100000).toFixed(rupees % 100000 === 0 ? 0 : 1)}L`;
  return "₹" + rupees.toLocaleString("en-IN", { maximumFractionDigits: 0 });
}

/** Big prices the Indian way: ₹25 lakh, ₹1.2 crore (sale listings). Smaller amounts as inr(). */
export function inrShort(paise: number | null | undefined, hi = false): string {
  if (paise === null || paise === undefined) return "—";
  const rs = paise / 100;
  const n = (v: number) => String(Number(v.toFixed(v < 10 ? 2 : 1)));
  if (rs >= 10000000) return `₹${n(rs / 10000000)} ${hi ? "करोड़" : "crore"}`;
  if (rs >= 100000) return `₹${n(rs / 100000)} ${hi ? "लाख" : "lakh"}`;
  return inr(paise);
}

export function dateIN(iso: string | null | undefined, withTime = false, hi = false): string {
  if (!iso) return "—";
  return new Date(iso).toLocaleString(hi ? "hi-IN" : "en-IN", {
    day: "numeric", month: hi ? "long" : "short", year: "numeric", timeZone: "Asia/Kolkata",
    ...(withTime ? { hour: "numeric", minute: "2-digit" } : {}),
  });
}

export function relativeTime(iso: string | null | undefined, hi = false): string {
  if (!iso) return "";
  const s = Math.round((Date.now() - new Date(iso).getTime()) / 1000);
  if (s < 60) return hi ? "अभी" : "just now";
  if (s < 3600) return hi ? `${Math.floor(s / 60)} मिनट पहले` : `${Math.floor(s / 60)} min ago`;
  if (s < 86400) return hi ? `${Math.floor(s / 3600)} घंटे पहले` : `${Math.floor(s / 3600)} h ago`;
  if (s < 86400 * 30) return hi ? `${Math.floor(s / 86400)} दिन पहले` : `${Math.floor(s / 86400)} d ago`;
  return dateIN(iso);
}

export const FURNISHING: Record<string, string> = { unfurnished: "Unfurnished", semi: "Semi-furnished", full: "Fully furnished" };
export const GENDER: Record<string, string> = { male: "Boys / Men", female: "Girls / Women", any: "Anyone" };
export const TENANT: Record<string, string> = { family: "Family", bachelor: "Bachelors", any: "Family & bachelors" };
export const FURNISHING_HI: Record<string, string> = { unfurnished: "बिना फ़र्नीचर", semi: "आंशिक फ़र्नीचर", full: "पूरा फ़र्नीचर" };
export const GENDER_HI: Record<string, string> = { male: "लड़के / पुरुष", female: "लड़कियाँ / महिलाएँ", any: "कोई भी" };
export const TENANT_HI: Record<string, string> = { family: "परिवार", bachelor: "बैचलर", any: "परिवार और बैचलर" };
export const furnishingLabel = (v: string, hi = false) => (hi ? FURNISHING_HI : FURNISHING)[v] ?? v;
export const genderLabel = (v: string, hi = false) => (hi ? GENDER_HI : GENDER)[v] ?? v;
export const tenantLabel = (v: string, hi = false) => (hi ? TENANT_HI : TENANT)[v] ?? v;

export function propertyFacts(p: { bedrooms: number | null; furnishing: string | null; category: { group: string; name: string; name_hi?: string | null }; beds?: { available: number } | null; gender_pref: string; area_sqft?: number | null }, hi = false): string[] {
  const out: string[] = [];
  if (p.bedrooms) out.push(`${p.bedrooms} BHK`);
  else out.push(hi && p.category.name_hi ? p.category.name_hi : p.category.name);
  if (p.beds) out.push(p.beds.available > 0 ? (hi ? `${p.beds.available} बेड खाली` : `${p.beds.available} bed${p.beds.available > 1 ? "s" : ""} free`) : hi ? "भरा हुआ" : "Full");
  if (p.furnishing) out.push(furnishingLabel(p.furnishing, hi));
  if (p.area_sqft) out.push(hi ? `${p.area_sqft} वर्ग फ़ुट` : `${p.area_sqft} sq ft`);
  if (p.gender_pref !== "any") out.push(p.gender_pref === "male" ? (hi ? "लड़के" : "Boys") : hi ? "लड़कियाँ" : "Girls");
  return out;
}

/** "1 month" / "2 months" */
export const monthsLabel = (n: number, hi = false) => (hi ? `${n} महीने` : `${n} month${n === 1 ? "" : "s"}`);

/** Short money terms for cards: "1 month advance · Deposit ₹18,000", or null when neither is asked. */
export function moveInTerms(p: { deposit: number; advance_months?: number }, hi = false): string | null {
  const parts: string[] = [];
  if (p.advance_months) parts.push(hi ? `${monthsLabel(p.advance_months, true)} का एडवांस` : `${monthsLabel(p.advance_months)} advance`);
  if (p.deposit > 0) parts.push(hi ? `सिक्योरिटी ${inr(p.deposit)}` : `Deposit ${inr(p.deposit)}`);
  return parts.length ? parts.join(" · ") : null;
}
