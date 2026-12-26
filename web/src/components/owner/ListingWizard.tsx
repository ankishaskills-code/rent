"use client";
import Link from "next/link";
import { useRouter } from "next/navigation";
import { createContext, useContext, useEffect, useMemo, useState } from "react";
import { api, ClientApiError } from "@/lib/client";
import type { OwnerProperty } from "@/lib/owner-types";
import type { Amenity, Category, FurnishingItem, Locality, PhotoLabel } from "@/lib/types";
import { shrinkImage } from "@/lib/shrink-image";
import { Icon } from "../Icon";

/** Where the wizard reads and writes: the owner's own API, or staff posting for an owner (admin "assist" routes). */
export type AssistTarget = { ownerId: number; ownerName: string };
type Target = { assist: AssistTarget | null; create: string; item: (id: string) => string; edit: (id: string) => string; list: string; done: string };
function targetFor(assist: AssistTarget | null | undefined): Target {
  return assist
    ? { assist, create: `admin/users/${assist.ownerId}/properties`, item: (id) => `admin/assist/properties/${id}`, edit: (id) => `/admin/users/${assist.ownerId}/listing/${id}`,
        list: `/admin/users/${assist.ownerId}`, done: `/admin/users/${assist.ownerId}` }
    : { assist: null, create: "owner/properties", item: (id) => `owner/properties/${id}`, edit: (id) => `/owner/listings/${id}/edit`, list: "/owner/listings", done: "/owner/listings?status=pending" };
}
const TargetCtx = createContext<Target>(targetFor(null));

type Props = { assist?: AssistTarget | null; initial: OwnerProperty | null; categories: Category[]; localities: Locality[]; amenities: Amenity[]; furnishingItems?: FurnishingItem[]; photoLabels?: PhotoLabel[]; citySlug: string; startStep?: number; roles?: string[];
  /** False while everything is free (launch): no upgrade prompts. */
  paidPlans?: boolean };

const STEPS = ["Basics", "Details & rent", "Description", "Photos", "Review"];
const rupees = (paise: number | null | undefined) => (paise ? String(Math.round(paise / 100)) : "");
const paise = (r: string) => (r.trim() === "" ? null : Math.round(Number(r.replace(/[^\d.]/g, "")) * 100));

/** Home, flat and room are one choice for an owner ("Home / flat / room"); their exact types stay as the sub-choices. */
const HOME_GROUPS = ["home", "flat", "room"];
const homeGroup = (g: string) => (HOME_GROUPS.includes(g) ? "homes" : g);
function forOwners(cats: Category[]): Category[] {
  const parts = cats.filter((c) => HOME_GROUPS.includes(c.slug));
  if (parts.length < 2) return cats;
  const merged: Category = { id: 0, group: "homes", name: "Home / flat / room", name_hi: "घर / फ़्लैट / कमरा", slug: "homes", icon: "home",
    children: parts.flatMap((p) => p.children ?? []), field_schema: {} };
  const at = cats.indexOf(parts[0]);
  const rest = cats.filter((c) => !HOME_GROUPS.includes(c.slug));
  return [...rest.slice(0, at), merged, ...rest.slice(at)];
}

export function ListingWizard({ initial, categories: rawCategories, localities: initialLocalities, amenities, furnishingItems = [], photoLabels = [], citySlug, startStep = 0, roles = [], paidPlans = true, assist = null }: Props) {
  const T = useMemo(() => targetFor(assist), [assist]);
  return <TargetCtx.Provider value={T}><Wizard {...{ initial, categories: rawCategories, localities: initialLocalities, amenities, furnishingItems, photoLabels, citySlug, startStep, roles, paidPlans }} /></TargetCtx.Provider>;
}

function Wizard({ initial, categories: rawCategories, localities: initialLocalities, amenities, furnishingItems = [], photoLabels = [], citySlug, startStep = 0, roles = [], paidPlans = true }: Props) {
  const T = useContext(TargetCtx);
  const router = useRouter();
  const categories = useMemo(() => forOwners(rawCategories), [rawCategories]);
  const [step, setStep] = useState(initial ? Math.min(startStep, 4) : 0);
  const [p, setP] = useState<OwnerProperty | null>(initial);
  const [localities, setLocalities] = useState(initialLocalities);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [errors, setErrors] = useState<Record<string, string[]>>({});

  // Form state (rupees in the UI, paise in the API)
  const [f, setF] = useState(() => absorbFurniture(amenities, {
    group: homeGroup(initial?.category.group ?? ""), category_id: initial?.category_id ?? 0, purpose: initial?.purpose ?? "sale", title: initial?.title ?? "", locality_id: initial?.locality_id ?? 0,
    rent: rupees(initial?.rent), deposit: rupees(initial?.deposit), advance_months: String(initial?.advance_months ?? 0), maintenance: rupees(initial?.maintenance),
    available_from: (() => { const today = new Date().toISOString().slice(0, 10); const d = initial?.available_from; return d && d > today ? d : today; })(),
    bedrooms: initial?.bedrooms?.toString() ?? "", bathrooms: initial?.bathrooms?.toString() ?? "", furnishing: initial?.furnishing ?? "",
    floor: initial?.floor?.toString() ?? "", total_floors: initial?.total_floors?.toString() ?? "", area_sqft: initial?.area_sqft?.toString() ?? "",
    parking: initial?.parking ?? "", water_supply: initial?.water_supply ?? "", power_backup: initial?.power_backup ?? false,
    electricity_included: initial?.electricity_included ?? false, food_available: initial?.food_available ?? false,
    gender_pref: initial?.gender_pref ?? "any", tenant_pref: initial?.tenant_pref ?? "any",
    description: initial?.description ?? "", rules: initial?.rules ?? "", address: initial?.address ?? "",
    lat: initial?.lat?.toString() ?? "", lng: initial?.lng?.toString() ?? "", contact_pref: initial?.contact_pref ?? "chat",
    amenity_ids: initial?.amenity_ids ?? [] as number[],
    furnishing_items: { ...(initial?.furnishing_items ?? {}) } as Record<string, number>,
    furnishing_other: initial?.furnishing_other ?? "",
  }));
  const set = <K extends keyof typeof f>(k: K, v: (typeof f)[K]) => setF((x) => absorbFurniture(amenities, { ...x, [k]: v }));
  const furnished = f.furnishing === "semi" || f.furnishing === "full";
  // For a furnished listing, furniture (Bed, AC…) is in the checklist on step 2, not in amenities.
  const amenityChoices = furnished ? amenities.filter((a) => !a.furnishing_key) : amenities;

  // PG owner → PG / hostel; property dealer → property / plot; owner → home / flat / room (+ roommate). "List another type" shows all.
  const [allTypes, setAllTypes] = useState(false);
  const kindOf = (slug: string) => (["pg", "hostel", "coliving"].includes(slug) ? "pg" : slug === "property" ? "dealer" : "owner");
  const kinds = new Set([...(roles.includes("pg_owner") ? ["pg"] : []), ...(roles.includes("agent") ? ["dealer"] : []), ...(roles.includes("owner") ? ["owner"] : [])]);
  const shownGroups = allTypes || kinds.size === 0 || (f.group !== "" && !kinds.has(kindOf(f.group)))
    ? categories : categories.filter((g) => kinds.has(kindOf(g.slug)));
  const group = categories.find((g) => g.slug === f.group);
  // Property / Plot (dealers) can be sold or rented; everything else is a rental.
  const saleGroup = !!(group?.field_schema?.sale);
  const selling = saleGroup && f.purpose === "sale";
  const sub = group?.children?.find((c) => c.id === f.category_id);
  const schema = sub?.field_schema ?? group?.field_schema ?? {};
  const hidden = (k: string) => schema.hidden?.includes(k);
  const req = (k: string) => schema.required?.includes(k);
  const hasRooms = !!schema.has_rooms;
  const locked = p?.status === "pending" || p?.status === "suspended";

  function fieldErr(k: string) { return errors[k]?.[0]; }

  function payloadFor(s: number): Record<string, unknown> {
    const n = (v: string) => (v.trim() === "" ? null : Number(v));
    if (s === 0) return { category_id: f.category_id, purpose: saleGroup ? f.purpose : "rent", title: f.title.trim(), locality_id: f.locality_id };
    if (s === 1) return {
      purpose: saleGroup ? f.purpose : "rent", rent: paise(f.rent),
      ...(selling ? {} : { deposit: paise(f.deposit) ?? 0, advance_months: Number(f.advance_months), maintenance: paise(f.maintenance) ?? 0, available_from: f.available_from || null }),
      ...(hidden("bedrooms") ? {} : { bedrooms: n(f.bedrooms) }), bathrooms: n(f.bathrooms), furnishing: f.furnishing || null,
      ...(f.furnishing === "semi" || f.furnishing === "full"
        ? { furnishing_items: f.furnishing_items, furnishing_other: f.furnishing_other.trim() || null }
        : { furnishing_items: {}, furnishing_other: null }),
      floor: n(f.floor), total_floors: n(f.total_floors), area_sqft: n(f.area_sqft), parking: f.parking || null, water_supply: f.water_supply || null,
      power_backup: f.power_backup, electricity_included: f.electricity_included, food_available: f.food_available,
      ...(saleGroup ? {} : { gender_pref: f.gender_pref }), ...(hidden("tenant_pref") ? {} : { tenant_pref: f.tenant_pref }),
    };
    if (s === 2) return {
      description: f.description || null, rules: f.rules || null, address: f.address || null, contact_pref: f.contact_pref, amenity_ids: f.amenity_ids,
      // Furniture moved over from amenities must be saved with this step too.
      ...(furnished ? { furnishing_items: f.furnishing_items } : {}),
      ...(f.lat && f.lng ? { lat: Number(f.lat), lng: Number(f.lng) } : {}),
    };
    return {};
  }

  async function saveStep(goTo: number) {
    setBusy(true); setError(""); setErrors({});
    try {
      if (step <= 2) {
        const body = payloadFor(step);
        const res = p
          ? await api<{ data: OwnerProperty }>(`${T.item(p.id)}`, { method: "PATCH", body })
          : await api<{ data: OwnerProperty }>(T.create, { body });
        setP(res.data);
        if (!p) { router.replace(`${T.edit(res.data.id)}?step=${goTo}`); }
      }
      setStep(goTo);
      window.scrollTo({ top: 0, behavior: "smooth" });
    } catch (e) {
      if (e instanceof ClientApiError) { setError(e.message); setErrors(e.errors ?? {}); } else setError("Couldn't save. Check your connection.");
    } finally { setBusy(false); }
  }

  return (
    <div className="space-y-5">
      <ol className="flex gap-1 overflow-x-auto text-xs" aria-label="Steps">
        {STEPS.map((s, i) => (
          <li key={s} className="flex-1">
            <button type="button" disabled={!p && i > 0} onClick={() => p && setStep(i)} aria-current={i === step ? "step" : undefined}
              className={`w-full rounded-lg border px-2 py-2 font-semibold ${i === step ? "border-brand-600 bg-brand-600 text-white" : i < step ? "border-brand-200 bg-brand-50 text-brand-700" : "border-ink-100 bg-white text-ink-500"}`}>
              {i + 1}. {s}
            </button>
          </li>
        ))}
      </ol>

      {locked && <p className="rounded-lg bg-accent-500/10 p-3 text-sm">This listing is {p?.status === "pending" ? "under review" : "suspended"} and can&apos;t be edited right now.</p>}
      {p?.status === "active" && step <= 2 && <p className="rounded-lg bg-brand-50 p-3 text-sm">Changing the title, rent, advance, deposit, description, address or rules sends a live listing back for a quick review.</p>}

      <div className="card space-y-5 p-5">
        {step === 0 && (
          <>
            <fieldset>
              <legend className="label">What are you listing?</legend>
              <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
                {shownGroups.map((g) => (
                  <button key={g.slug} type="button" onClick={() => { set("group", g.slug); set("category_id", g.children?.length === 1 ? g.children[0].id : 0); }}
                    aria-pressed={f.group === g.slug} className={`flex flex-col items-center gap-1 rounded-lg border p-3 text-sm font-semibold ${f.group === g.slug ? "border-brand-600 bg-brand-50 text-brand-700" : "border-ink-300"}`}>
                    <Icon name={g.icon ?? "home"} />{g.name}
                  </button>
                ))}
              </div>
              {shownGroups.length < categories.length && (
                <button type="button" className="mt-2 text-sm font-semibold text-brand-700 underline" onClick={() => setAllTypes(true)}>List another type</button>
              )}
            </fieldset>
            {group && (group.children?.length ?? 0) > 1 && (
              <fieldset>
                <legend className="label">Type</legend>
                <div className="flex flex-wrap gap-2">
                  {group.children!.map((c) => (
                    <button key={c.id} type="button" onClick={() => set("category_id", c.id)} aria-pressed={f.category_id === c.id}
                      className={`chip px-3 py-2 text-sm ${f.category_id === c.id ? "bg-brand-600 text-white" : ""}`}>{c.name}</button>
                  ))}
                </div>
                {fieldErr("category_id") && <p className="mt-1 text-sm text-red-700">{fieldErr("category_id")}</p>}
              </fieldset>
            )}
            {saleGroup && (
              <fieldset>
                <legend className="label">Sell or give on rent? / बेचना है या किराये पर?</legend>
                <div className="flex flex-wrap gap-2">
                  {([["sale", "For sale / बेचना है"], ["rent", "For rent / किराये पर"]] as const).map(([v, l]) => (
                    <button key={v} type="button" onClick={() => set("purpose", v)} aria-pressed={f.purpose === v}
                      className={`chip px-3 py-2 text-sm ${f.purpose === v ? "bg-brand-600 text-white" : ""}`}>{l}</button>
                  ))}
                </div>
              </fieldset>
            )}
            <label className="block"><span className="label">Listing title</span>
              <input className="input" maxLength={150} value={f.title} onChange={(e) => set("title", e.target.value)} placeholder={group?.slug === "property" ? "e.g. 1000 sq ft residential plot near main road" : group?.slug === "pg" ? "e.g. Girls PG with homely food near Kashi Nagar" : "e.g. 2 BHK family flat with balcony in Kashi Nagar"} />
              <span className="mt-1 block text-xs text-ink-500">{f.title.length}/150 · at least 10 characters</span>
              {fieldErr("title") && <span className="text-sm text-red-700">{fieldErr("title")}</span>}
            </label>
            <LocalityPicker citySlug={citySlug} localities={localities} value={f.locality_id} onChange={(id) => set("locality_id", id)}
              onAdded={(l) => { setLocalities((ls) => [...ls, l]); set("locality_id", l.id); }} error={fieldErr("locality_id")} />
          </>
        )}

        {step === 1 && (
          <>
            {hasRooms && <p className="rounded-lg bg-brand-50 p-3 text-sm">For PGs and hostels, add room types with per-bed rent in the next screen after saving — the listing shows the lowest bed rent automatically. Enter an indicative rent here.</p>}
            <div className="grid gap-4 sm:grid-cols-3">
              <Money label={selling ? "Total price (₹)" : hasRooms ? "Rent per bed (₹/month)" : "Monthly rent (₹)"} value={f.rent} onChange={(v) => set("rent", v)} required error={fieldErr("rent")} />
              {!selling && <>
              <Sel label="Advance rent" v={f.advance_months} on={(v) => set("advance_months", v)} err={fieldErr("advance_months")}
                opts={[["0", "No advance"], ["1", "1 month"], ["2", "2 months"], ["3", "3 months"], ["6", "6 months"]]} />
              <Money label="Security deposit (₹, refundable)" value={f.deposit} onChange={(v) => set("deposit", v)} required={req("deposit")} error={fieldErr("deposit")} />
              <Money label="Maintenance (₹/month)" value={f.maintenance} onChange={(v) => set("maintenance", v)} error={fieldErr("maintenance")} />
              <label><span className="label">Available from *</span><input type="date" className="input" value={f.available_from} min={new Date().toISOString().slice(0, 10)} onChange={(e) => set("available_from", e.target.value)} />{fieldErr("available_from") && <span className="text-sm text-red-700">{fieldErr("available_from")}</span>}</label>
              </>}
              {!hidden("bedrooms") && <Num label="Bedrooms" v={f.bedrooms} on={(v) => set("bedrooms", v)} required={req("bedrooms")} err={fieldErr("bedrooms")} />}
              {!hidden("bathrooms") && <Num label="Bathrooms" v={f.bathrooms} on={(v) => set("bathrooms", v)} required={req("bathrooms")} err={fieldErr("bathrooms")} />}
              {!hidden("furnishing") && <Sel label="Furnishing" v={f.furnishing} on={(v) => set("furnishing", v)} required={req("furnishing")} opts={[["", "Select"], ["unfurnished", "Unfurnished"], ["semi", "Semi-furnished"], ["full", "Fully furnished"]]} err={fieldErr("furnishing")} />}
              <Num label="Floor (0 = ground)" v={f.floor} on={(v) => set("floor", v)} required={req("floor")} err={fieldErr("floor")} />
              <Num label="Total floors" v={f.total_floors} on={(v) => set("total_floors", v)} err={fieldErr("total_floors")} />
              <Num label="Area (sq ft)" v={f.area_sqft} on={(v) => set("area_sqft", v)} required={req("area_sqft")} err={fieldErr("area_sqft")} />
              <Sel label="Parking" v={f.parking} on={(v) => set("parking", v)} opts={[["", "Select"], ["none", "No parking"], ["bike", "Bike"], ["car", "Car"], ["both", "Car & bike"]]} />
              <Sel label="Water supply" v={f.water_supply} on={(v) => set("water_supply", v)} opts={[["", "Select"], ["24x7", "24×7"], ["municipal", "Municipal"], ["borewell", "Borewell"], ["both", "Municipal + borewell"]]} />
              {!saleGroup && <Sel label="Available for" v={f.gender_pref} on={(v) => set("gender_pref", v)} required={req("gender_pref")} opts={[["any", "Anyone"], ["male", "Boys / men"], ["female", "Girls / women"]]} />}
              {!hidden("tenant_pref") && <Sel label="Preferred tenants" v={f.tenant_pref} on={(v) => set("tenant_pref", v)} opts={[["any", "Family & bachelors"], ["family", "Family only"], ["bachelor", "Bachelors only"]]} />}
            </div>
            {(f.furnishing === "semi" || f.furnishing === "full") && furnishingItems.length > 0 && (
              <FurnishingPicker items={furnishingItems} value={f.furnishing_items} onChange={(v) => set("furnishing_items", v)}
                other={f.furnishing_other} onOther={(v) => set("furnishing_other", v)} otherError={fieldErr("furnishing_other")}
                error={fieldErr("furnishing_items")} />
            )}
            <div className="flex flex-wrap gap-5 text-sm">
              <Check label="Power backup" v={f.power_backup} on={(v) => set("power_backup", v)} />
              <Check label="Electricity included in rent" v={f.electricity_included} on={(v) => set("electricity_included", v)} />
              {!hidden("food_available") && <Check label="Food available" v={f.food_available} on={(v) => set("food_available", v)} />}
            </div>
          </>
        )}

        {step === 2 && (
          <>
            <label className="block"><span className="label">Description *</span>
              <textarea className="input min-h-32" maxLength={5000} value={f.description} onChange={(e) => set("description", e.target.value)} placeholder="What's nearby, who it suits, what's included… (at least 30 characters)" />
              <span className="text-xs text-ink-500">{f.description.length}/5000</span>
            </label>
            <fieldset>
              <legend className="label">Amenities <span className="font-normal text-ink-500">(optional)</span></legend>
              <p className="mb-2 text-xs text-ink-500">
                Tap only the ones your place has.{furnished && " Furniture and appliances go in the furnishing list on step 2."}{" "}
                <strong className="text-ink-700">{f.amenity_ids.filter((id) => amenityChoices.some((a) => a.id === id)).length} selected</strong>
              </p>
              <div className="flex flex-wrap gap-1.5">
                {amenityChoices.map((a) => {
                  const on = f.amenity_ids.includes(a.id);
                  return <button key={a.id} type="button" aria-pressed={on} onClick={() => set("amenity_ids", on ? f.amenity_ids.filter((x) => x !== a.id) : [...f.amenity_ids, a.id])}
                    className={`chip ${on ? "border-brand-600 bg-brand-600 text-white" : ""}`}>{on ? "✓ " : "+ "}{a.name}</button>;
                })}
              </div>
            </fieldset>
            <label className="block"><span className="label">House rules</span><textarea className="input" maxLength={2000} value={f.rules} onChange={(e) => set("rules", e.target.value)} placeholder="e.g. No smoking inside. Gate closes at 10 PM." /></label>
            <label className="block"><span className="label">Full address (private)</span><input className="input" maxLength={500} value={f.address} onChange={(e) => set("address", e.target.value)} placeholder="House no., street, landmark" />
              <span className="text-xs text-ink-500">Never shown publicly. Shared only with tenants whose visit you confirm.</span></label>
            <div className="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
              <label><span className="label">Map latitude</span><input className="input" inputMode="decimal" value={f.lat} onChange={(e) => set("lat", e.target.value)} placeholder="27.9479" /></label>
              <label><span className="label">Map longitude</span><input className="input" inputMode="decimal" value={f.lng} onChange={(e) => set("lng", e.target.value)} placeholder="80.7820" /></label>
              <button type="button" className="btn-outline" onClick={() => navigator.geolocation?.getCurrentPosition((pos) => { set("lat", pos.coords.latitude.toFixed(6)); set("lng", pos.coords.longitude.toFixed(6)); }, () => setError("Couldn't read your location. Enter it manually or skip."))}>
                <Icon name="pin" className="h-4 w-4" />Use my location
              </button>
            </div>
            <p className="-mt-3 text-xs text-ink-500">Optional. Tenants see only an approximate area on the map.</p>
            <Sel label="How should tenants contact you?" v={f.contact_pref} on={(v) => set("contact_pref", v)} opts={[["chat", "In-app chat only (number stays private)"], ["whatsapp", "Chat + WhatsApp"], ["call", "Chat + phone call"], ["all", "Chat, WhatsApp and call"]]} />
          </>
        )}

        {step === 3 && p && <PhotoManager paidPlans={paidPlans} property={p} onChange={setP} labels={photoLabels} />}

        {step === 4 && p && <Review paidPlans={paidPlans} p={p} hasRooms={hasRooms} />}

        {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-800">{error}</p>}

        <div className="flex flex-wrap justify-between gap-2 border-t border-ink-100 pt-4">
          <button type="button" className="btn-ghost" disabled={step === 0 || busy} onClick={() => setStep(step - 1)}>← Back</button>
          {step < 4 ? (
            <button type="button" className="btn-primary" disabled={busy || locked || (step === 0 && (!f.category_id || f.title.trim().length < 10 || !f.locality_id))}
              onClick={() => saveStep(step + 1)}>{busy ? "Saving…" : step <= 2 ? "Save & continue" : "Continue"}</button>
          ) : null}
        </div>
      </div>
      {p && <p className="text-center text-xs text-ink-500">Draft saved automatically at each step. <Link href={T.list} className="underline">{T.assist ? `Back to ${T.assist.ownerName}` : "Back to my listings"}</Link></p>}
    </div>
  );
}

function Money({ label, value, onChange, required, error }: { label: string; value: string; onChange: (v: string) => void; required?: boolean; error?: string }) {
  return (
    <label><span className="label">{label}{required && " *"}</span>
      <div className="flex"><span className="inline-flex items-center rounded-l-lg border border-r-0 border-ink-300 bg-ink-100 px-3 text-sm">₹</span>
        <input className="input rounded-l-none" inputMode="numeric" value={value} onChange={(e) => onChange(e.target.value.replace(/[^\d]/g, ""))} /></div>
      {value && <span className="text-xs text-ink-500">₹{Number(value).toLocaleString("en-IN")}</span>}
      {error && <span className="block text-sm text-red-700">{error}</span>}
    </label>
  );
}
function Num({ label, v, on, required, err }: { label: string; v: string; on: (v: string) => void; required?: boolean; err?: string }) {
  return <label><span className="label">{label}{required && " *"}</span><input className="input" inputMode="numeric" value={v} onChange={(e) => on(e.target.value.replace(/[^\d-]/g, ""))} />{err && <span className="text-sm text-red-700">{err}</span>}</label>;
}
function Sel({ label, v, on, opts, required, err }: { label: string; v: string; on: (v: string) => void; opts: [string, string][]; required?: boolean; err?: string }) {
  return <label><span className="label">{label}{required && " *"}</span><select className="input" value={v} onChange={(e) => on(e.target.value)}>{opts.map(([a, b]) => <option key={a} value={a}>{b}</option>)}</select>{err && <span className="text-sm text-red-700">{err}</span>}</label>;
}
function Check({ label, v, on }: { label: string; v: boolean; on: (v: boolean) => void }) {
  return <label className="flex items-center gap-2"><input type="checkbox" className="h-4 w-4 shrink-0 accent-brand-600" checked={v} onChange={(e) => on(e.target.checked)} />{label}</label>;
}

function LocalityPicker({ citySlug, localities, value, onChange, onAdded, error }: { citySlug: string; localities: Locality[]; value: number; onChange: (id: number) => void; onAdded: (l: Locality) => void; error?: string }) {
  const T = useContext(TargetCtx);
  const [adding, setAdding] = useState(false);
  const [name, setName] = useState("");
  const [msg, setMsg] = useState("");
  return (
    <div>
      <label className="block"><span className="label">Locality / mohalla</span>
        <select className="input" value={value || ""} onChange={(e) => onChange(Number(e.target.value))}>
          <option value="">Select locality</option>
          {localities.map((l) => <option key={l.id} value={l.id}>{l.name}{l.name_hi ? ` · ${l.name_hi}` : ""}</option>)}
        </select>
      </label>
      {error && <p className="text-sm text-red-700">{error}</p>}
      {T.assist ? <p className="mt-1 text-xs text-ink-500">Mohalla not listed? Add it under Admin → Localities first.</p> : !adding ? <button type="button" className="mt-1 text-sm font-semibold text-brand-700" onClick={() => setAdding(true)}>My mohalla isn&apos;t listed — add it</button> : (
        <div className="mt-2 flex flex-wrap gap-2">
          <input className="input flex-1" placeholder="e.g. Shiv Colony" value={name} onChange={(e) => setName(e.target.value)} maxLength={60} aria-label="New locality name" />
          <button type="button" className="btn-outline" onClick={async () => {
            setMsg("");
            try {
              const r = await api<{ data: { id: number; name: string; name_hi: string | null; slug: string; city_id: number; status: string } }>(`cities/${citySlug}/localities`, { body: { name } });
              onAdded({ ...r.data, is_popular: false });
              setMsg(r.data.status === "approved" ? `“${r.data.name}” already exists — selected.` : `Added “${r.data.name}”. It's usable now and appears publicly after a quick review.`);
              setAdding(false); setName("");
            } catch (e) { setMsg(e instanceof ClientApiError ? e.message : "Couldn't add."); }
          }}>Add</button>
        </div>
      )}
      {msg && <p role="status" className="mt-1 text-sm text-ink-700">{msg}</p>}
    </div>
  );
}

function PhotoManager({ property, onChange, labels, paidPlans }: { property: OwnerProperty; onChange: (p: OwnerProperty) => void; labels: PhotoLabel[]; paidPlans: boolean }) {
  const T = useContext(TargetCtx);
  const [uploading, setUploading] = useState(0);
  const [msg, setMsg] = useState("");
  const images = useMemo(() => property.media.filter((m) => m.type === "image").sort((a, b) => a.sort - b.sort), [property.media]);
  const video = property.media.find((m) => m.type === "video");
  const processing = images.some((m) => m.status === "processing");

  const reload = async () => onChange((await api<{ data: OwnerProperty }>(`${T.item(property.id)}`)).data);
  useEffect(() => { if (!processing) return; const t = setTimeout(reload, 2500); return () => clearTimeout(t); });

  async function upload(files: FileList | null, type: "image" | "video") {
    if (!files?.length) return;
    setMsg("");
    for (const file of Array.from(files)) {
      setUploading((n) => n + 1);
      try {
        // Photos are made smaller on the phone first (same look, much faster upload).
        const body = type === "image" ? await shrinkImage(file) : file;
        const fd = new FormData(); fd.append("file", body); fd.append("type", type);
        await api(`${T.item(property.id)}/media`, { form: fd });
      }
      catch (e) { setMsg(`${file.name}: ${e instanceof ClientApiError ? e.message : "upload failed"}`); }
      finally { setUploading((n) => n - 1); }
    }
    await reload();
  }
  async function move(id: number, dir: -1 | 1) {
    const ids = images.map((m) => m.id); const i = ids.indexOf(id); const j = i + dir;
    if (j < 0 || j >= ids.length) return;
    [ids[i], ids[j]] = [ids[j], ids[i]];
    await api(`${T.item(property.id)}/media-order`, { method: "PUT", body: { ids } }); await reload();
  }

  return (
    <div className="space-y-4">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <p className="text-sm text-ink-700"><strong>{images.length}</strong> of {property.limits.max_photos} photos{property.limits.max_photos < 15 && <> · {T.assist ? "Premium allows 15 + video" : <Link href="/owner/plans" className="text-brand-700 underline">Premium allows 15 + video</Link>}</>}</p>
        <label className={`btn-primary cursor-pointer ${images.length >= property.limits.max_photos ? "pointer-events-none opacity-60" : ""}`}>
          <Icon name="plus" className="h-4 w-4" />Add photos
          <input type="file" accept="image/jpeg,image/png,image/webp" multiple className="sr-only" onChange={(e) => { upload(e.target.files, "image"); e.target.value = ""; }} />
        </label>
      </div>
      <p className="text-xs text-ink-500">JPG, PNG or WebP, at least 400×300. Photos are made smaller automatically before upload, without losing quality. Bright, horizontal photos of each room work best. Location data in photos is removed automatically.</p>
      {labels.length > 0 && images.some((m) => !m.room_type) && (
        <p className="rounded-lg bg-brand-50 px-3 py-2 text-sm text-brand-900">Tell tenants what each photo shows: pick <strong>Bedroom</strong>, <strong>Kitchen</strong>, <strong>Bathroom</strong>… under each photo.</p>
      )}
      {uploading > 0 && <p className="text-sm text-brand-700">Uploading {uploading} file(s)…</p>}
      {msg && <p role="alert" className="text-sm text-red-700">{msg}</p>}
      {images.length === 0 ? <div className="grid place-items-center rounded-lg border-2 border-dashed border-ink-300 p-10 text-sm text-ink-500">Add at least one photo to submit your listing.</div> : (
        <ul className="grid grid-cols-2 gap-3 sm:grid-cols-3">
          {images.map((m, i) => (
            <li key={m.id} className="overflow-hidden rounded-lg border border-ink-100 bg-white">
              <div className="relative aspect-[4/3] bg-ink-100">
                {m.status === "ready" && m.urls?.thumb ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={m.urls.thumb} alt={`Photo ${i + 1}`} className="h-full w-full object-cover" />
                  : <div className="grid h-full place-items-center text-xs text-ink-500">{m.status === "failed" ? "Couldn't process — delete and retry" : "Processing…"}</div>}
                {m.is_thumbnail && <span className="absolute left-1 top-1 rounded bg-brand-600 px-1.5 py-0.5 text-[10px] font-bold text-white">Cover</span>}
              </div>
              {labels.length > 0 && <PhotoLabelPicker propertyId={property.id} media={m} labels={labels} onSaved={reload} />}
              <div className="flex flex-wrap gap-1 p-1.5 text-xs">
                <button type="button" className="btn-ghost px-2 py-1" disabled={i === 0} onClick={() => move(m.id, -1)} aria-label="Move earlier">←</button>
                <button type="button" className="btn-ghost px-2 py-1" disabled={i === images.length - 1} onClick={() => move(m.id, 1)} aria-label="Move later">→</button>
                {!m.is_thumbnail && m.status === "ready" && <button type="button" className="btn-ghost px-2 py-1" onClick={async () => { await api(`${T.item(property.id)}/media/${m.id}`, { method: "PATCH", body: { is_thumbnail: true } }); await reload(); }}>Set cover</button>}
                <button type="button" className="btn-ghost ml-auto px-2 py-1 text-red-700" onClick={async () => { if (!confirm("Delete this photo?")) return; await api(`${T.item(property.id)}/media/${m.id}`, { method: "DELETE" }); await reload(); }}>Delete</button>
              </div>
            </li>
          ))}
        </ul>
      )}
      <div className="border-t border-ink-100 pt-4">
        <p className="text-sm font-semibold">Video tour</p>
        {video ? (
          <div className="mt-2 flex items-center gap-3 text-sm"><span>✓ Video added</span><button type="button" className="text-red-700 underline" onClick={async () => { await api(`${T.item(property.id)}/media/${video.id}`, { method: "DELETE" }); await reload(); }}>Remove</button></div>
        ) : property.limits.allow_video ? (
          <label className="btn-outline mt-2 cursor-pointer">Upload video (MP4, up to 50 MB)<input type="file" accept="video/mp4,video/quicktime,video/webm" className="sr-only" onChange={(e) => upload(e.target.files, "video")} /></label>
        ) : paidPlans ? <p className="mt-1 text-sm text-ink-500">Available with <Link href={`/owner/plans?listing=${property.id}`} className="text-brand-700 underline">Premium</Link>.</p>
          : <p className="mt-1 text-sm text-ink-500">Video upload is not available yet.</p>}
      </div>
    </div>
  );
}

/** "What's in this photo?" — Bedroom / Kitchen / … or Other with a short caption. Saves as soon as it changes. */
function PhotoLabelPicker({ propertyId, media, labels, onSaved }: { propertyId: string; media: OwnerProperty["media"][number]; labels: PhotoLabel[]; onSaved: () => Promise<void> }) {
  const T = useContext(TargetCtx);
  const [room, setRoom] = useState(media.room_type ?? "");
  const [caption, setCaption] = useState(media.caption ?? "");
  const [err, setErr] = useState("");
  const [saving, setSaving] = useState(false);
  async function save(nextRoom: string, nextCaption: string) {
    setSaving(true); setErr("");
    try {
      await api(`${T.item(propertyId)}/media/${media.id}`, { method: "PATCH", body: { room_type: nextRoom || null, caption: nextRoom === "other" ? nextCaption.trim() || null : null } });
      await onSaved();
    } catch (e) { setErr(e instanceof ClientApiError ? e.message : "Couldn't save."); }
    finally { setSaving(false); }
  }
  return (
    <div className="space-y-1 px-1.5 pt-1.5">
      <label className="sr-only" htmlFor={`room-${media.id}`}>What&apos;s in this photo?</label>
      <select id={`room-${media.id}`} className={`input py-1.5 text-sm ${room ? "" : "text-ink-500"}`} value={room} disabled={saving}
        onChange={(e) => { setRoom(e.target.value); if (e.target.value !== "other") void save(e.target.value, ""); }}>
        <option value="">What&apos;s in this photo?</option>
        {labels.map((l) => <option key={l.key} value={l.key}>{l.name}</option>)}
      </select>
      {room === "other" && (
        <input className="input py-1.5 text-sm" maxLength={30} placeholder="e.g. Pooja room" value={caption} disabled={saving}
          onChange={(e) => setCaption(e.target.value)} onBlur={() => void save("other", caption)}
          onKeyDown={(e) => { if (e.key === "Enter") { e.preventDefault(); void save("other", caption); } }} />
      )}
      {err && <p role="alert" className="text-xs text-red-700">{err}</p>}
    </div>
  );
}

function Review({ p, hasRooms, paidPlans }: { p: OwnerProperty; hasRooms: boolean; paidPlans: boolean }) {
  const T = useContext(TargetCtx);
  const router = useRouter();
  const [busy, setBusy] = useState(false);
  const [err, setErr] = useState<string[]>([]);
  const ready = p.media.some((m) => m.type === "image" && m.status === "ready");
  const canSubmit = ["draft", "rejected"].includes(p.status);
  return (
    <div className="space-y-4">
      <div><p className="text-sm text-ink-500">Title</p><p className="font-semibold">{p.title}</p></div>
      <div className="grid gap-3 text-sm sm:grid-cols-3">
        <div><p className="text-ink-500">Type</p><p className="font-medium">{p.category.name}</p></div>
        <div><p className="text-ink-500">Locality</p><p className="font-medium">{p.locality.name}{!p.locality.approved && " (pending review)"}</p></div>
        <div><p className="text-ink-500">Rent</p><p className="font-medium">{p.rent ? `₹${(p.rent / 100).toLocaleString("en-IN")}` : "Not set"}</p></div>
        <div><p className="text-ink-500">Photos</p><p className="font-medium">{p.media.filter((m) => m.type === "image").length}</p></div>
        <div><p className="text-ink-500">Status</p><p className="font-medium capitalize">{p.status}</p></div>
        {hasRooms && <div><p className="text-ink-500">Beds</p><p className="font-medium">{p.beds_total ? `${p.beds_available} free of ${p.beds_total}` : "No rooms yet"}</p></div>}
      </div>
      <ul className="space-y-1 text-sm">
        <li>{ready ? "✅" : "⬜"} At least one photo</li>
        <li>{(p.description?.length ?? 0) >= 30 ? "✅" : "⬜"} Description (30+ characters)</li>
        <li>{p.rent ? "✅" : "⬜"} Rent</li>
        {hasRooms && <li>{p.beds_total ? "✅" : "⬜"} At least one room type — {T.assist ? "the owner adds rooms & beds from their account" : <Link className="text-brand-700 underline" href={`/owner/listings/${p.id}/rooms`}>manage rooms & beds</Link>}</li>}
      </ul>
      {err.length > 0 && <ul role="alert" className="list-inside list-disc rounded-lg bg-red-50 p-3 text-sm text-red-800">{err.map((e) => <li key={e}>{e}</li>)}</ul>}
      {canSubmit ? (
        <button type="button" className="btn-primary w-full sm:w-auto" disabled={busy} onClick={async () => {
          setBusy(true); setErr([]);
          try { await api(`${T.item(p.id)}/submit`, { method: "POST" }); router.push(T.done); router.refresh(); }
          catch (e) {
            if (e instanceof ClientApiError) setErr(e.errors ? Object.values(e.errors).flat() : [e.message]);
            if (e instanceof ClientApiError && e.status === 402 && paidPlans) setErr((x) => [...x, "Upgrade to the Business plan for more live listings, or pause another listing."]);
            setBusy(false);
          }
        }}>{busy ? "Submitting…" : "Submit for review"}</button>
      ) : <p className="text-sm text-ink-700">This listing is <strong>{p.status}</strong>. Your changes are saved.</p>}
      <p className="text-xs text-ink-500">Listings are reviewed by our team (usually within a few hours) to keep fake ads out.</p>
    </div>
  );
}

/** "What's included?" checklist for semi / fully furnished listings, with counts for items like beds and fans. */
function FurnishingPicker({ items, value, onChange, other, onOther, otherError, error }: {
  items: FurnishingItem[]; value: Record<string, number>; onChange: (v: Record<string, number>) => void;
  other: string; onOther: (v: string) => void; otherError?: string; error?: string;
}) {
  const setCount = (key: string, n: number) => {
    const next = { ...value };
    if (n <= 0) delete next[key]; else next[key] = Math.min(n, 20);
    onChange(next);
  };
  const picked = Object.keys(value).length;
  return (
    <fieldset className="rounded-xl border border-ink-100 bg-canvas p-4">
      <legend className="px-1 text-sm font-semibold">What&apos;s included? <span className="font-normal text-ink-500">(semi-furnished and furnished)</span></legend>
      <p className="mb-3 text-xs text-ink-500">Tick the items you provide. Tenants see this list on your listing, so they know exactly what they get.{picked > 0 && ` ${picked} selected.`}</p>
      <ul className="grid grid-cols-2 gap-2 xl:grid-cols-3">
        {items.map((it) => {
          const n = value[it.key] ?? 0;
          const on = n > 0;
          return (
            <li key={it.key} className={`flex min-h-11 flex-wrap items-center justify-end gap-x-2 gap-y-1 rounded-lg border px-2.5 py-1.5 text-sm ${on ? "border-brand-500 bg-brand-50" : "border-ink-100 bg-white"}`}>
              <label className="flex min-h-8 min-w-0 flex-1 basis-24 cursor-pointer items-center gap-2 leading-tight">
                <input type="checkbox" className="h-4 w-4 accent-brand-600" checked={on} onChange={(e) => setCount(it.key, e.target.checked ? 1 : 0)} />
                <span>{it.name}</span>
              </label>
              {on && it.countable && (
                <span className="flex shrink-0 items-center gap-1" role="group" aria-label={`Number of ${it.name}`}>
                  <button type="button" className="grid h-7 w-7 place-items-center rounded-md border border-ink-300 bg-white font-bold" onClick={() => setCount(it.key, n - 1)} aria-label={`Fewer ${it.name}`}>−</button>
                  <span className="w-5 text-center font-semibold tabular-nums" aria-live="polite">{n}</span>
                  <button type="button" className="grid h-7 w-7 place-items-center rounded-md border border-ink-300 bg-white font-bold disabled:opacity-40" onClick={() => setCount(it.key, n + 1)} disabled={n >= 20} aria-label={`More ${it.name}`}>+</button>
                </span>
              )}
            </li>
          );
        })}
      </ul>
      <label className="mt-3 block">
        <span className="label">Other items (optional)</span>
        <input className="input" maxLength={200} value={other} onChange={(e) => onOther(e.target.value)} placeholder="Anything not in the list, e.g. Shoe rack, mirror, iron" />
        <span className="text-xs text-ink-500">Separate items with commas. Don&apos;t add phone numbers or links. {other.length}/200</span>
        {otherError && <span className="block text-sm text-red-700">{otherError}</span>}
      </label>
      {error && <p className="mt-2 text-sm text-red-700">{error}</p>}
    </fieldset>
  );
}

/**
 * A furnished listing keeps furniture in the checklist: furniture picked as an amenity (older listings, or
 * picked before choosing "furnished") moves into the checklist so nothing is lost or shown twice.
 */
function absorbFurniture<T extends { furnishing: string; amenity_ids: number[]; furnishing_items: Record<string, number> }>(amenities: Amenity[], s: T): T {
  if (s.furnishing !== "semi" && s.furnishing !== "full") return s;
  const moved = amenities.filter((a) => a.furnishing_key && s.amenity_ids.includes(a.id));
  if (!moved.length) return s;
  const items = { ...s.furnishing_items };
  for (const a of moved) items[a.furnishing_key!] = Math.max(1, items[a.furnishing_key!] ?? 0);
  return { ...s, furnishing_items: items, amenity_ids: s.amenity_ids.filter((id) => !moved.some((a) => a.id === id)) };
}
