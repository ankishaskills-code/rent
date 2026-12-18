import Link from "next/link";
import { getPaidPlans } from "@/lib/catalog";
import { apiGet, getMe } from "@/lib/api";
import { dateIN, inr } from "@/lib/format";
import type { OwnerProperty } from "@/lib/owner-types";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";

const TABS = ["", "active", "pending", "draft", "paused", "rented", "rejected", "expired"];

export default async function MyListings({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const paid = await getPaidPlans();
  const { status = "" } = await searchParams;
  const r = await apiGet<{ data: OwnerProperty[]; meta: { active_listings_used: number; active_listings_limit: number | null } }>("owner/properties", { auth: true, searchParams: { status: TABS.includes(status) ? status : "" } });
  return (
    <>
      <PageHeader title="My listings" sub={`${r.meta.active_listings_used} of ${r.meta.active_listings_limit ?? "∞"} live listings used`} action={<Link href="/owner/listings/new" className="btn-accent">+ Add listing</Link>} />
      {(await getMe())?.profile_hidden && (
        <div role="status" className="card mb-4 border-amber-300 bg-amber-50 p-4 text-sm">
          <p className="font-semibold">Your profile is hidden</p>
          <p className="text-ink-700">No one can see these listings. <Link href="/dashboard/profile" className="font-semibold text-brand-700 underline">Show my profile again</Link></p>
        </div>
      )}
      <div className="mb-4 flex gap-1 overflow-x-auto pb-1">
        {TABS.map((t) => <Link key={t} href={t ? `?status=${t}` : "?"} className={`chip shrink-0 capitalize ${status === t ? "bg-brand-600 text-white" : ""}`}>{t || "All"}</Link>)}
      </div>
      {r.data.length === 0 ? <EmptyState icon="building" title="No listings here" action={<Link href="/owner/listings/new" className="btn-primary mt-2">Add your first listing</Link>} /> : (
        <ul className="space-y-3">
          {r.data.map((p) => {
            const thumb = p.media.find((m) => m.is_thumbnail && m.urls)?.urls?.thumb ?? p.media.find((m) => m.urls?.thumb)?.urls?.thumb;
            const pg = ["pg", "hostel", "coliving"].includes(p.category.group);
            return (
              <li key={p.id} className="card p-4">
                <div className="flex gap-4">
                  {thumb ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={thumb} alt="" className="h-20 w-28 shrink-0 rounded-lg object-cover" /> : <div className="grid h-20 w-28 shrink-0 place-items-center rounded-lg bg-ink-100 text-xs text-ink-500">No photo</div>}
                  <div className="min-w-0 flex-1">
                    <div className="flex flex-wrap items-center gap-2">
                      <StatusBadge status={p.status} />
                      {p.is_featured && <span className="chip bg-accent-500/20">Featured</span>}
                      {p.is_premium && !p.is_featured && <span className="chip">Premium</span>}
                      {!p.locality.approved && <span className="chip" title="Your new locality is awaiting approval">Locality pending</span>}
                    </div>
                    <p className="mt-1 truncate font-semibold">{p.title}</p>
                    <p className="text-sm text-ink-500">{p.locality.name} · {p.rent ? inr(p.rent) : "Rent not set"}{pg && p.beds_total !== null ? ` · ${p.beds_available}/${p.beds_total} beds free` : ""}</p>
                    <p className="text-xs text-ink-500">{p.stats.views} views · {p.stats.saves} saves · {p.stats.enquiries} enquiries{p.expires_at && p.status === "active" ? ` · expires ${dateIN(p.expires_at)}` : ""}</p>
                  </div>
                </div>
                {p.rejection_reason && p.status === "rejected" && <p className="mt-3 rounded-lg bg-red-50 p-2 text-sm text-red-800"><strong>Rejected:</strong> {p.rejection_reason}. Edit the listing and submit again.</p>}
                {p.status === "pending" && <p className="mt-3 text-sm text-ink-500">Under review — usually within a few hours. You can edit after the review.</p>}
                <div className="mt-3 flex flex-wrap gap-2">
                  {p.status !== "pending" && p.status !== "suspended" && <Link href={`/owner/listings/${p.id}/edit`} className="btn-outline px-3 py-1.5 text-xs">Edit</Link>}
                  {pg && <Link href={`/owner/listings/${p.id}/rooms`} className="btn-outline px-3 py-1.5 text-xs">Rooms & beds</Link>}
                  {["draft", "rejected"].includes(p.status) && <Action path={`owner/properties/${p.id}/submit`} label="Submit for review" className="btn-primary px-3 py-1.5 text-xs" />}
                  {p.status === "active" && <Action path={`owner/properties/${p.id}/pause`} label="Pause" />}
                  {p.status === "paused" && <Action path={`owner/properties/${p.id}/resume`} label="Resume" className="btn-primary px-3 py-1.5 text-xs" />}
                  {["active", "paused"].includes(p.status) && <Action path={`owner/properties/${p.id}/rented`} label="Mark as rented" confirm="Mark as rented? It will be hidden from search." />}
                  {["expired", "rented"].includes(p.status) && <Action path={`owner/properties/${p.id}/renew`} label="Renew" className="btn-primary px-3 py-1.5 text-xs" />}
                  {p.status === "active" && <Link href={p.url_path} className="btn-ghost px-3 py-1.5 text-xs">View</Link>}
                  <Link href={`/owner/listings/${p.id}/analytics`} className="btn-ghost px-3 py-1.5 text-xs">Analytics</Link>
                  {paid && ["active", "pending", "paused"].includes(p.status) && !p.is_featured && <Link href={`/owner/plans?listing=${p.id}`} className="btn-ghost px-3 py-1.5 text-xs font-semibold text-[#92400e]">Boost</Link>}
                  <Action path={`owner/properties/${p.id}`} method="DELETE" label="Delete" confirm="Delete this listing permanently?" className="btn-ghost px-3 py-1.5 text-xs text-red-700" />
                </div>
              </li>
            );
          })}
        </ul>
      )}
    </>
  );
}
