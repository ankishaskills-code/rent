import Link from "next/link";
import { apiGet } from "@/lib/api";
import { PageHeader, Stat } from "@/components/dash/Shell";

type Day = { day: string; web: number; app: number; searches: number; views: number; enquiries: number; messages: number };
type Count = { value: string; count: number; zero: number };
type Listing = { id: string; title: string; status: string; locality: string | null; views: number; saves: number; enquiries: number; reveals: number };
type A = {
  days: number; from: string; daily: Day[];
  funnel: { visitors: number; searchers: number; listing_views: number; saves: number; enquiries: number; owner_replied: number; visit_requests: number; contact_unlocks: number; signups: number };
  replies: { rate: number | null; median_minutes: number | null; unanswered: { id: number; hours: number; created_at: string; property: { id: string; title: string }; owner: { id: number; name: string } }[] };
  listings: { top: Listing[]; no_enquiries: Listing[] };
  searches: {
    total: number; zero_results: number;
    localities: { name: string; name_hi: string | null; count: number; zero: number; live_listings: number }[];
    categories: Count[]; purposes: Count[]; queries: Count[];
    budgets: { min: number; max: number | null; count: number }[];
    zero_recent: { day: string; source: string; locality: string | null; category: string | null; purpose: string | null; max_rent: number | null; q: string | null }[];
  };
};

const n = (x: number) => x.toLocaleString("en-IN");
const pct = (a: number, b: number) => (b ? `${Math.round((100 * a) / b)}%` : "—");
const rupees = (x: number) => `₹${x.toLocaleString("en-IN")}`;
const duration = (m: number | null) => (m === null ? "—" : m < 60 ? `${m} min` : m < 1440 ? `${Math.round(m / 60)} hr` : `${Math.round(m / 1440)} days`);
const GROUPS: Record<string, string> = { "home,flat,room": "Homes & rooms", "pg,hostel": "PG / hostel", property: "Property / plot" };
const slugLabel = (s: string) => GROUPS[s] ?? s.replace(/,/g, ", ").replace(/-/g, " ").replace(/^./, (c) => c.toUpperCase());

function Section({ title, sub, children }: { title: string; sub?: string; children: React.ReactNode }) {
  return (
    <section className="mt-8">
      <h2 className="text-lg font-bold">{title}</h2>
      {sub && <p className="mb-3 text-sm text-ink-500">{sub}</p>}
      {!sub && <div className="mb-3" />}
      {children}
    </section>
  );
}

function Empty({ text }: { text: string }) {
  return <p className="card p-4 text-sm text-ink-500">{text}</p>;
}

/** Visitors per day (website + app); hover shows searches, listing views, enquiries and chat messages. */
function DailyChart({ days }: { days: Day[] }) {
  const max = Math.max(1, ...days.map((d) => d.web + d.app));
  const step = days.length > 31 ? 7 : days.length > 10 ? 3 : 1;
  return (
    <div className="card p-4">
      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <p className="font-semibold">Visitors per day</p>
        <p className="flex gap-3 text-xs text-ink-500"><span><i className="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-brand-600" />Website</span><span><i className="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-amber-500" />App</span></p>
      </div>
      <div className="mt-3 flex h-40 items-end gap-[3px]" role="img" aria-label="Visitors per day">
        {days.map((d, i) => (
          <div key={d.day} className="flex h-full min-w-0 flex-1 flex-col items-center gap-1"
            title={`${d.day}: ${d.web} website, ${d.app} app · ${d.searches} searches · ${d.views} listing views · ${d.enquiries} enquiries · ${d.messages} chat messages`}>
            <div className="flex w-full flex-1 flex-col justify-end">
              <div className="flex w-full flex-col overflow-hidden rounded-t bg-ink-100" style={{ height: `${((d.web + d.app) / max) * 100}%`, minHeight: 2 }}>
                <div className="bg-amber-500" style={{ flex: d.app }} /><div className="bg-brand-600" style={{ flex: d.web }} />
              </div>
            </div>
            <span className="h-3 text-[10px] text-ink-500">{i % step === 0 || i === days.length - 1 ? Number(d.day.slice(8, 10)) : ""}</span>
          </div>
        ))}
      </div>
      <p className="mt-2 text-xs text-ink-500">Hover a bar to see that day's searches, listing views, enquiries and chat messages.</p>
    </div>
  );
}

/** Each step of the journey as a bar, with the share of visitors who reached it. */
function Funnel({ f }: { f: A["funnel"] }) {
  const steps: [string, number, string][] = [
    ["Visited the site or app", f.visitors, "Unique visitors in this period"],
    ["Searched", f.searchers, "Visitors who ran at least one search"],
    ["Listing views", f.listing_views, "Times a listing page was opened"],
    ["Saved a listing", f.saves, ""],
    ["Sent an enquiry", f.enquiries, "Chats started with an owner"],
    ["Owner replied", f.owner_replied, "Enquiries the owner answered"],
    ["Visit requested", f.visit_requests, ""],
    ["Contact unlocked", f.contact_unlocks, "Renter got the owner's number"],
  ];
  const max = Math.max(1, ...steps.map((s) => s[1]));
  return (
    <div className="card divide-y divide-ink-100">
      {steps.map(([label, v, hint], i) => (
        <div key={label} className="grid grid-cols-[1fr_auto] items-center gap-x-4 gap-y-1 p-3 sm:grid-cols-[220px_1fr_90px]">
          <div>
            <p className="text-sm font-semibold">{label}</p>{hint && <p className="text-xs text-ink-500">{hint}</p>}
            {i === 5 && f.enquiries > 0 && <p className="text-xs font-semibold text-brand-700">{pct(f.owner_replied, f.enquiries)} of enquiries got a reply</p>}
          </div>
          <p className="text-right text-lg font-bold sm:order-3">{n(v)}</p>
          <div className="col-span-2 h-2.5 overflow-hidden rounded-full bg-ink-100 sm:col-span-1">
            <div className="h-full rounded-full bg-brand-600" style={{ width: `${(v / max) * 100}%` }} />
          </div>
        </div>
      ))}
    </div>
  );
}

function ListingTable({ rows }: { rows: Listing[] }) {
  return (
    <div className="card overflow-x-auto">
      <table className="w-full text-sm">
        <thead className="bg-ink-50 text-left text-xs text-ink-500"><tr><th className="p-3">Listing</th><th className="p-3 text-right">Views</th><th className="p-3 text-right">Saves</th><th className="p-3 text-right">Enquiries</th><th className="p-3 text-right">Numbers seen</th></tr></thead>
        <tbody className="divide-y divide-ink-100">
          {rows.map((r) => (
            <tr key={r.id}>
              <td className="p-3"><Link href={`/property/${r.id}`} className="font-semibold hover:underline">{r.title}</Link><p className="text-xs text-ink-500">{r.locality ?? "—"} · {r.status}</p></td>
              <td className="p-3 text-right font-semibold">{n(r.views)}</td><td className="p-3 text-right">{n(r.saves)}</td>
              <td className="p-3 text-right">{n(r.enquiries)}</td><td className="p-3 text-right">{n(r.reveals)}</td>
            </tr>
          ))}
        </tbody>
      </table>
    </div>
  );
}

function CountList({ title, rows, label = slugLabel }: { title: string; rows: Count[]; label?: (s: string) => string }) {
  return (
    <div className="card p-4">
      <p className="mb-2 font-semibold">{title}</p>
      {rows.length === 0 ? <p className="text-sm text-ink-500">No data yet.</p> : (
        <ul className="space-y-1.5 text-sm">
          {rows.map((r) => (
            <li key={r.value} className="flex justify-between gap-3">
              <span className="truncate">{label(r.value)}</span>
              <span className="shrink-0 text-ink-500">{n(r.count)}{r.zero > 0 && <span className="ml-1 text-red-700">({n(r.zero)} no result)</span>}</span>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

export default async function AdminAnalytics({ searchParams }: { searchParams: Promise<{ days?: string }> }) {
  const { days: raw } = await searchParams;
  const days = ["7", "30", "90"].includes(raw ?? "") ? raw! : "30";
  const a = (await apiGet<{ data: A }>("admin/analytics", { auth: true, searchParams: { days } })).data;
  const f = a.funnel;
  const s = a.searches;

  return (
    <>
      <PageHeader title="Analytics" sub={`How people use RentMyGhar since ${a.from}. Counts only — no one's chat messages are shown here.`}
        action={
          <div className="flex gap-1 rounded-full bg-ink-100 p-1 text-sm">
            {["7", "30", "90"].map((d) => (
              <Link key={d} href={`/admin/analytics?days=${d}`} className={`rounded-full px-3 py-1 ${d === days ? "bg-white font-semibold shadow-sm" : "text-ink-600"}`}>{d} days</Link>
            ))}
          </div>
        } />

      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Visitors" value={n(f.visitors)} hint="website + app, unique" />
        <Stat label="Searches" value={n(s.total)} hint={s.zero_results ? `${n(s.zero_results)} found nothing` : undefined} />
        <Stat label="Enquiries" value={n(f.enquiries)} hint={`${pct(f.owner_replied, f.enquiries)} answered`} />
        <Stat label="New sign-ups" value={n(f.signups)} />
      </div>

      <div className="mt-4"><DailyChart days={a.daily} /></div>

      <Section title="Visitor journey" sub="Where people drop off between arriving and talking to an owner.">
        <Funnel f={f} />
      </Section>

      <Section title="Are owners replying?" sub="A quick reply keeps renters on the site. Call owners who leave enquiries waiting.">
        <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
          <Stat label="Reply rate" value={a.replies.rate === null ? "—" : `${a.replies.rate}%`} hint="enquiries answered by the owner" />
          <Stat label="Typical reply time" value={duration(a.replies.median_minutes)} hint="median time to first reply" />
          <Stat label="Waiting over 24 hours" value={n(a.replies.unanswered.length)} hint="last 30 days, no reply yet" />
        </div>
        {a.replies.unanswered.length > 0 && (
          <div className="card mt-3 overflow-x-auto">
            <table className="w-full text-sm">
              <thead className="bg-ink-50 text-left text-xs text-ink-500"><tr><th className="p-3">Listing</th><th className="p-3">Owner</th><th className="p-3 text-right">Waiting</th></tr></thead>
              <tbody className="divide-y divide-ink-100">
                {a.replies.unanswered.map((e) => (
                  <tr key={e.id}>
                    <td className="p-3"><Link href={`/property/${e.property.id}`} className="font-semibold hover:underline">{e.property.title}</Link></td>
                    <td className="p-3"><Link href={`/admin/users/${e.owner.id}`} className="hover:underline">{e.owner.name}</Link></td>
                    <td className="p-3 text-right">{e.hours < 48 ? `${e.hours} hr` : `${Math.floor(e.hours / 24)} days`}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </Section>

      <Section title="What people are looking for" sub="Areas with searches but few or no live listings are where to find more owners.">
        {s.total === 0 ? <Empty text="No searches recorded yet. Searches are counted from the website and the app as people use them." /> : (
          <>
            <div className="card overflow-x-auto">
              <table className="w-full text-sm">
                <thead className="bg-ink-50 text-left text-xs text-ink-500"><tr><th className="p-3">Locality</th><th className="p-3 text-right">Searches</th><th className="p-3 text-right">Found nothing</th><th className="p-3 text-right">Live listings</th></tr></thead>
                <tbody className="divide-y divide-ink-100">
                  {s.localities.length === 0 && <tr><td colSpan={4} className="p-3 text-ink-500">No searches by locality yet.</td></tr>}
                  {s.localities.map((l) => (
                    <tr key={l.name}>
                      <td className="p-3 font-semibold">{l.name}{(l.live_listings === 0 || l.zero > 0) && <span className="chip ml-2 bg-amber-100 text-amber-900">needs owners</span>}</td>
                      <td className="p-3 text-right">{n(l.count)}</td>
                      <td className={`p-3 text-right ${l.zero ? "font-semibold text-red-700" : ""}`}>{n(l.zero)}</td>
                      <td className="p-3 text-right">{n(l.live_listings)}</td>
                    </tr>
                  ))}
                </tbody>
              </table>
            </div>
            <div className="mt-3 grid gap-3 md:grid-cols-3">
              <CountList title="Property type" rows={s.categories} />
              <CountList title="Typed searches" rows={s.queries} label={(x) => `“${x}”`} />
              <div className="card p-4">
                <p className="mb-2 font-semibold">Budget (max rent)</p>
                <ul className="space-y-1.5 text-sm">
                  {s.budgets.map((b) => (
                    <li key={b.min} className="flex justify-between"><span>{b.max ? `${rupees(b.min)} – ${rupees(b.max)}` : `Above ${rupees(b.min - 1)}`}</span><span className="text-ink-500">{n(b.count)}</span></li>
                  ))}
                </ul>
                <p className="mt-2 text-xs text-ink-500">Only searches with a rent limit are counted here.</p>
              </div>
            </div>
            {s.zero_recent.length > 0 && (
              <div className="card mt-3 p-4">
                <p className="mb-2 font-semibold">Recent searches that found nothing</p>
                <ul className="space-y-1 text-sm">
                  {s.zero_recent.map((z, i) => (
                    <li key={i} className="flex flex-wrap gap-x-2 text-ink-700">
                      <span className="text-ink-500">{z.day.slice(0, 10)} · {z.source}</span>
                      <span>{[z.locality, z.category && slugLabel(z.category), z.purpose === "sale" ? "for sale" : null, z.max_rent ? `up to ${rupees(z.max_rent)}` : null, z.q && `“${z.q}”`].filter(Boolean).join(" · ") || "all listings"}</span>
                    </li>
                  ))}
                </ul>
              </div>
            )}
          </>
        )}
      </Section>

      <Section title="Listings people look at" sub="Most-viewed listings in this period.">
        {a.listings.top.length === 0 ? <Empty text="No listing views recorded in this period." /> : <ListingTable rows={a.listings.top} />}
      </Section>

      {a.listings.no_enquiries.length > 0 && (
        <Section title="Viewed but no enquiries" sub="5 or more views and nobody contacted the owner — the photos, rent or details may need work.">
          <ListingTable rows={a.listings.no_enquiries} />
        </Section>
      )}

      <p className="mt-8 text-xs text-ink-500">Privacy: visitors and searches are counted with a random id kept in the person's browser or app — no name, phone number or IP address. Chat message text is never shown in the admin panel; abusive messages reach admins only when a user reports them.</p>
    </>
  );
}
