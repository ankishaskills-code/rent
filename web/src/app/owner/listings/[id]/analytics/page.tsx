import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import { PageHeader, Stat } from "@/components/dash/Shell";

type Day = { date: string; views: number; saves: number; enquiries: number; visit_requests: number; contact_reveals: number };
type A = { lifetime: { views: number; saves: number; enquiries: number; contact_reveals: number }; last_7_days: Omit<Day, "date">; daily: Day[] | null; advanced_analytics: boolean; upgrade_hint: string | null };

export default async function AnalyticsPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-z]{26}$/.test(id)) notFound();
  const r = await apiGetOrNull<{ data: A }>(`owner/properties/${id}/analytics`, { auth: true });
  if (!r) notFound();
  const a = r.data;
  const max = Math.max(1, ...(a.daily ?? []).map((d) => d.views));
  return (
    <>
      <PageHeader title="Listing analytics" />
      <h2 className="mb-2 text-sm font-semibold text-ink-500">Lifetime</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Views" value={a.lifetime.views} /><Stat label="Saves" value={a.lifetime.saves} />
        <Stat label="Enquiries" value={a.lifetime.enquiries} /><Stat label="Contact reveals" value={a.lifetime.contact_reveals} />
      </div>
      <h2 className="mb-2 mt-6 text-sm font-semibold text-ink-500">Last 7 days</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-5">
        <Stat label="Views" value={a.last_7_days.views} /><Stat label="Saves" value={a.last_7_days.saves} /><Stat label="Enquiries" value={a.last_7_days.enquiries} />
        <Stat label="Visit requests" value={a.last_7_days.visit_requests} /><Stat label="Contact reveals" value={a.last_7_days.contact_reveals} />
      </div>
      {a.daily ? (
        <section className="card mt-6 p-5">
          <h2 className="font-bold">Daily views — last 30 days</h2>
          <div className="mt-4 flex h-40 items-end gap-1" role="img" aria-label="Bar chart of daily views">
            {a.daily.map((d) => (
              <div key={d.date} className="group relative flex-1">
                <div className="w-full rounded-t bg-brand-500 transition group-hover:bg-brand-700" style={{ height: `${Math.max(2, (d.views / max) * 150)}px` }} />
                <span className="pointer-events-none absolute bottom-full left-1/2 z-10 mb-1 hidden -translate-x-1/2 whitespace-nowrap rounded bg-ink-900 px-2 py-1 text-xs text-white group-hover:block">{d.date.slice(5)}: {d.views} views, {d.enquiries} enq.</span>
              </div>
            ))}
          </div>
          <div className="mt-1 flex justify-between text-xs text-ink-500"><span>{a.daily[0].date.slice(5)}</span><span>Today</span></div>
        </section>
      ) : (
        <div className="card mt-6 flex flex-wrap items-center justify-between gap-3 p-5"><p className="text-sm">{a.upgrade_hint}</p><Link href={`/owner/plans?listing=${id}`} className="btn-accent">Upgrade</Link></div>
      )}
    </>
  );
}
