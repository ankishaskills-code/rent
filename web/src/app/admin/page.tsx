import { apiGet } from "@/lib/api";
import { inr } from "@/lib/format";
import { PageHeader, Stat } from "@/components/dash/Shell";

type S = {
  users: { total: number; tenants: number; owners: number; suspended: number; deletion_requested: number; new_7_days: number };
  properties: { total: number; by_status?: Record<string, number>; active: number; pending_approval: number; suspended: number; possible_duplicates: number };
  reported_listings: number; open_reports: number; pending_verifications: number; pending_localities: number;
  enquiries: { total: number; last_7_days: number }; roommate_profiles: number; premium_subscriptions: number; revenue: { total: number; this_month: number };
  visitors?: Visitors;
};
type Day = { day: string; web: number; app: number; download: number };
type Visitors = {
  web: { today: number; last_7_days: number; last_30_days: number; total: number };
  app: { today: number; last_7_days: number; last_30_days: number };
  installs: { total: number; new_7_days: number; active_7_days: number };
  downloads: { today: number; last_7_days: number; total: number };
  daily: Day[];
};

const n = (x: number) => x.toLocaleString("en-IN");

/** Last 14 days as small bars: website visitors and app users per day. */
function DailyBars({ days }: { days: Day[] }) {
  const max = Math.max(1, ...days.map((d) => d.web + d.app));
  return (
    <div className="card mt-3 p-4">
      <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
        <p className="font-semibold">Last 14 days</p>
        <p className="flex gap-3 text-xs text-ink-500"><span><i className="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-brand-600" />Website</span><span><i className="mr-1 inline-block h-2.5 w-2.5 rounded-sm bg-amber-500" />App</span></p>
      </div>
      <div className="mt-3 flex h-36 items-end gap-1.5" role="img" aria-label="Daily website visitors and app users for the last 14 days">
        {days.map((d) => (
          <div key={d.day} className="flex h-full flex-1 flex-col items-center gap-1" title={`${d.day}: ${d.web} website, ${d.app} app, ${d.download} downloads`}>
            <div className="flex w-full flex-1 flex-col items-center justify-end">
              <span className="text-[10px] text-ink-500">{d.web + d.app || ""}</span>
              <div className="flex w-full flex-col overflow-hidden rounded-t bg-ink-100" style={{ height: `${((d.web + d.app) / max) * 100}%`, minHeight: 2 }}>
                <div className="bg-amber-500" style={{ flex: d.app }} /><div className="bg-brand-600" style={{ flex: d.web }} />
              </div>
            </div>
            <span className="text-[10px] text-ink-500">{Number(d.day.slice(8, 10))}</span>
          </div>
        ))}
      </div>
    </div>
  );
}

const STATUS_LABEL: Record<string, string> = { pending: "pending review", draft: "draft", paused: "paused", rented: "rented/sold", expired: "expired", rejected: "rejected", suspended: "suspended" };
/** "1 draft · 1 paused" — what the listings that are not live are doing. */
const notLive = (b?: Record<string, number>) => Object.entries(b ?? {}).filter(([k, n]) => k !== "active" && n > 0).map(([k, n]) => `${n} ${STATUS_LABEL[k] ?? k}`).join(" · ") || undefined;
const firstNotLive = (b?: Record<string, number>) => Object.entries(b ?? {}).find(([k, n]) => k !== "active" && n > 0)?.[0] ?? "pending";

export default async function AdminHome() {
  const s = (await apiGet<{ data: S }>("admin/stats", { auth: true })).data;
  return (
    <>
      <PageHeader title="Admin dashboard" sub="Figures refresh every minute." />
      <h2 className="mb-2 text-sm font-semibold text-ink-500">Needs action</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        <Stat label="Listings to approve" value={s.properties.pending_approval} href="/admin/listings" />
        <Stat label="Open reports" value={s.open_reports} href="/admin/reports" hint={`${s.reported_listings} listings reported`} />
        <Stat label="Verifications" value={s.pending_verifications} href="/admin/verifications" />
        <Stat label="New localities" value={s.pending_localities} href="/admin/localities" />
        <Stat label="Possible duplicates" value={s.properties.possible_duplicates} href="/admin/listings?flag=duplicate" />
      </div>
      {s.visitors && (<>
        <h2 className="mb-2 mt-6 text-sm font-semibold text-ink-500">Visitors &amp; app</h2>
        <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
          <Stat label="Website visitors today" value={n(s.visitors.web.today)} hint={`${n(s.visitors.web.last_7_days)} in 7 days · ${n(s.visitors.web.last_30_days)} in 30 days`} />
          <Stat label="App users today" value={n(s.visitors.app.today)} hint={`${n(s.visitors.app.last_7_days)} in 7 days · ${n(s.visitors.app.last_30_days)} in 30 days`} />
          <Stat label="App installs" value={n(s.visitors.installs.total)} hint={`+${n(s.visitors.installs.new_7_days)} this week · ${n(s.visitors.installs.active_7_days)} active`} />
          <Stat label="APK downloads" value={n(s.visitors.downloads.total)} hint={`${n(s.visitors.downloads.today)} today · ${n(s.visitors.downloads.last_7_days)} in 7 days`} />
        </div>
        <DailyBars days={s.visitors.daily} />
        <p className="mt-2 text-xs text-ink-500">Each browser or phone counts once a day. Installs count phones that opened app 1.0.44 or newer. Website visitors since counting started: {n(s.visitors.web.total)}.</p>
      </>)}
      <h2 className="mb-2 mt-6 text-sm font-semibold text-ink-500">Marketplace</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Total users" value={s.users.total} hint={`+${s.users.new_7_days} this week`} href="/admin/users" />
        <Stat label="Tenants" value={s.users.tenants} /><Stat label="Owners / PG / agents" value={s.users.owners} />
        <Stat label="Suspended users" value={s.users.suspended} hint={`${s.users.deletion_requested} deletion requests`} />
        <Stat label="Total listings" value={s.properties.total} hint={notLive(s.properties.by_status)} href={`/admin/listings?status=${firstNotLive(s.properties.by_status)}`} /><Stat label="Live listings" value={s.properties.active} href="/admin/listings?status=active" />
        <Stat label="Enquiries" value={s.enquiries.total} hint={`${s.enquiries.last_7_days} this week`} />
        <Stat label="Roommate profiles" value={s.roommate_profiles} />
      </div>
      <h2 className="mb-2 mt-6 text-sm font-semibold text-ink-500">Revenue</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        <Stat label="Active paid plans" value={s.premium_subscriptions} href="/admin/payments" />
        <Stat label="Revenue this month" value={inr(s.revenue.this_month)} /><Stat label="Total revenue" value={inr(s.revenue.total)} />
      </div>
    </>
  );
}
