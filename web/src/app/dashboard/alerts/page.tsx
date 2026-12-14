import Link from "next/link";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { Action } from "@/components/dash/Action";
import { DEFAULT_CITY } from "@/lib/config";

type Alert = { id: number; label: string; filters: Record<string, string | string[] | number | boolean>; city: { name: string; slug: string } | null;
  is_active: boolean; sent_count: number; last_sent_at: string | null; created_at: string };

/** Search page link for an alert's filters (same params the search page uses). */
function searchLink(a: Alert) {
  const qs = new URLSearchParams();
  if (a.city?.slug) qs.set("city", a.city.slug);
  for (const [k, v] of Object.entries(a.filters)) {
    if (Array.isArray(v)) v.forEach((x) => qs.append(`${k}[]`, String(x)));
    else qs.set(k, typeof v === "boolean" ? (v ? "1" : "0") : String(v));
  }
  qs.set("sort", "latest");
  return `/search?${qs}`;
}

export default async function AlertsPage() {
  const r = await apiGet<{ data: Alert[]; meta: { max: number } }>("me/alerts", { auth: true });
  return (
    <>
      <PageHeader title="My alerts" sub={`Get a notification when a new listing matches. You can keep up to ${r.meta.max} alerts.`}
        action={<Link href={`/${DEFAULT_CITY}/property-for-rent`} className="btn-primary">+ New alert</Link>} />
      {r.data.length === 0 ? (
        <EmptyState icon="star" title="No alerts yet"
          text="Search for what you want (area, budget, type), then tap “Notify me” at the top of the results."
          action={<Link href={`/${DEFAULT_CITY}/property-for-rent`} className="btn-primary mt-2">Start a search</Link>} />
      ) : (
        <ul className="space-y-3">
          {r.data.map((a) => (
            <li key={a.id} className="card flex flex-wrap items-center gap-3 p-4">
              <div className="min-w-0 flex-1">
                <p className="font-semibold">{a.label}</p>
                <p className="text-xs text-ink-500">
                  {a.is_active ? "On" : "Paused"} · {a.sent_count > 0 ? `${a.sent_count} new listing${a.sent_count > 1 ? "s" : ""} sent${a.last_sent_at ? `, last ${relativeTime(a.last_sent_at)}` : ""}` : "No matches yet"}
                </p>
              </div>
              <Link href={searchLink(a)} className="btn-ghost px-3 py-1.5 text-xs">See matches</Link>
              <Action path={`me/alerts/${a.id}`} method="PATCH" body={{ is_active: !a.is_active }} label={a.is_active ? "Pause" : "Turn on"} />
              <Action path={`me/alerts/${a.id}`} method="DELETE" label="Delete" confirm="Delete this alert?" className="btn-outline px-3 py-1.5 text-xs text-red-700" />
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
