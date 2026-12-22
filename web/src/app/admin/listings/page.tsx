import Link from "next/link";
import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { dateIN, inr, relativeTime } from "@/lib/format";
import type { OwnerProperty } from "@/lib/owner-types";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Pager, Tabs } from "@/components/admin/Tabs";

type R = { data: OwnerProperty[]; meta: { current_page: number; last_page: number; total: number } };

export default async function AdminListings({ searchParams }: { searchParams: Promise<{ status?: string; flag?: string; q?: string; page?: string }> }) {
  const { can } = await requireStaff("listings.approve");
  const sp = await searchParams;
  const status = sp.flag ? "" : sp.status ?? "pending";
  const r = await apiGet<R>("admin/listings", { auth: true, searchParams: { status: status || undefined, flag: sp.flag, q: sp.q, page: sp.page } });
  return (
    <>
      <PageHeader title="Listings" sub={`${r.meta.total} ${sp.flag ? `${sp.flag} ` : status} listings`} />
      <form className="mb-3 flex gap-2"><input name="q" aria-label="Search" defaultValue={sp.q} className="input max-w-sm" placeholder="Search title or listing ID" /><input type="hidden" name="status" value={status} /><button className="btn-outline">Search</button></form>
      <Tabs items={[["pending", "Pending review"], ["active", "Live"], ["draft", "Draft (not submitted)"], ["paused", "Paused by owner"], ["rented", "Rented / sold"], ["expired", "Expired"], ["rejected", "Rejected"], ["suspended", "Suspended"]]} current={sp.flag ? "" : status} />
      <div className="-mt-2 mb-4 flex gap-2 text-sm"><Link href="?flag=duplicate" className={`chip ${sp.flag === "duplicate" ? "bg-accent-500" : ""}`}>⚠ Possible duplicates</Link><Link href="?flag=reported" className={`chip ${sp.flag === "reported" ? "bg-accent-500" : ""}`}>⚑ Reported</Link></div>
      {r.data.length === 0 ? <EmptyState icon="check" title="Nothing here" text={status === "pending" ? "The review queue is empty. 🎉" : undefined} /> : (
        <ul className="space-y-3">
          {r.data.map((p) => {
            const imgs = p.media.filter((m) => m.type === "image" && m.urls?.thumb);
            return (
              <li key={p.id} className="card p-4">
                <div className="flex flex-wrap items-center gap-2">
                  <StatusBadge status={p.status} />
                  {p.flags.possible_duplicate && <span className="chip bg-accent-500/20">⚠ possible duplicate</span>}
                  {!p.locality.approved && <span className="chip">new locality: {p.locality.name}</span>}
                  <span className="text-xs text-ink-500">{p.submitted_at ? `submitted ${relativeTime(p.submitted_at)}` : `updated ${relativeTime(p.updated_at)}`}</span>
                </div>
                <p className="mt-1 font-semibold">{p.title}</p>
                <p className="text-sm text-ink-500">{p.category.name} · {p.locality.name} · {p.rent ? inr(p.rent) : "no rent"} · {p.advance_months ? `${p.advance_months} mo advance · ` : ""}deposit {inr(p.deposit ?? 0)} · ID {p.id}</p>
                {p.description && <p className="mt-1 line-clamp-2 text-sm text-ink-700">{p.description}</p>}
                {imgs.length > 0 && <div className="mt-2 flex gap-1.5 overflow-x-auto">{imgs.map((m) => /* eslint-disable-next-line @next/next/no-img-element */ <a key={m.id} href={m.urls!.large} target="_blank" rel="noreferrer" aria-label={`Open photo ${m.id} full size`}><img src={m.urls!.thumb} alt="" className="h-16 w-24 rounded object-cover" /></a>)}</div>}
                <div className="mt-3 flex flex-wrap gap-2">
                  <Link href={p.url_path} target="_blank" className="btn-ghost px-3 py-1.5 text-xs">Preview</Link>
                  {p.status === "pending" && <>
                    <Action path={`admin/listings/${p.id}/approve`} label="Approve" className="btn-primary px-3 py-1.5 text-xs" />
                    <Action path={`admin/listings/${p.id}/reject`} label="Reject…" prompt={{ field: "reason", question: "Reason shown to the owner (e.g. Photos are blurry, wrong rent)", min: 5 }} />
                  </>}
                  {can("listings.manage") && p.status !== "suspended" && p.status !== "pending" && <Action path={`admin/listings/${p.id}/suspend`} label="Suspend…" prompt={{ field: "reason", question: "Why suspend this listing?", min: 5 }} className="btn-ghost px-3 py-1.5 text-xs text-red-700" />}
                  {can("listings.manage") && p.status === "suspended" && <Action path={`admin/listings/${p.id}/unsuspend`} label="Unsuspend (back to review)" />}
                  {can("listings.feature") && p.status === "active" && (p.is_featured
                    ? <Action path={`admin/listings/${p.id}/feature`} body={{ days: 0 }} label="Unfeature" />
                    : <Action path={`admin/listings/${p.id}/feature`} label="Feature…" prompt={{ field: "days", question: "Feature for how many days?" }} />)}
                  {can("listings.manage") && <Action path={`admin/listings/${p.id}`} method="DELETE" label="Remove…" prompt={{ field: "reason", question: "Reason for removal", min: 5 }} className="btn-ghost px-3 py-1.5 text-xs text-red-700" />}
                </div>
                {p.expires_at && p.status === "active" && <p className="mt-2 text-xs text-ink-500">Expires {dateIN(p.expires_at)}</p>}
              </li>
            );
          })}
        </ul>
      )}
      <Pager page={r.meta.current_page} last={r.meta.last_page} base={`/admin/listings?status=${status}${sp.flag ? `&flag=${sp.flag}` : ""}`} />
    </>
  );
}
