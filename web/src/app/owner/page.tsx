import Link from "next/link";
import { getPaidPlans } from "@/lib/catalog";
import { apiGet } from "@/lib/api";
import { PageHeader, Stat } from "@/components/dash/Shell";
import { SuggestionBox } from "@/components/SuggestionBox";

type D = {
  listings: Record<"total" | "active" | "pending" | "draft" | "paused" | "rented" | "rejected" | "expired", number>;
  available_properties: number; views: number; saves: number; contact_reveals: number;
  enquiries: { total: number; new: number }; upcoming_visits: number; unread_messages: number;
  plan: { code: string; name: string; active_listings_used: number; active_listings_limit: number | null };
};

export default async function OwnerHome() {
  const paid = await getPaidPlans();
  const d = (await apiGet<{ data: D }>("owner/dashboard", { auth: true })).data;
  const limit = d.plan.active_listings_limit;
  return (
    <>
      <PageHeader title="Owner dashboard" action={<Link href="/owner/listings/new" className="btn-accent">+ Add listing</Link>} />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Total listings" value={d.listings.total} href="/owner/listings" />
        <Stat label="Live" value={d.listings.active} href="/owner/listings?status=active" hint={d.listings.pending ? `${d.listings.pending} under review` : undefined} />
        <Stat label="New enquiries" value={d.enquiries.new} href="/owner/enquiries?status=new" hint={`${d.enquiries.total} total`} />
        <Stat label="Upcoming visits" value={d.upcoming_visits} href="/owner/visits" />
        <Stat label="Listing views" value={d.views.toLocaleString("en-IN")} />
        <Stat label="Saved by tenants" value={d.saves} />
        <Stat label="Contact reveals" value={d.contact_reveals} />
        <Stat label="Unread messages" value={d.unread_messages} href="/dashboard/messages" />
      </div>
      <div className="card mt-6 flex flex-wrap items-center justify-between gap-4 p-5">
        <div>
          <p className="text-sm text-ink-500">Current plan</p>
          <p className="text-lg font-bold">{d.plan.name}</p>
          <p className="text-sm text-ink-700">{d.plan.active_listings_used} of {limit ?? "unlimited"} live listing{limit === 1 ? "" : "s"} used</p>
          {limit !== null && <div className="mt-2 h-2 w-56 overflow-hidden rounded-full bg-ink-100"><div className="h-full bg-brand-600" style={{ width: `${Math.min(100, (d.plan.active_listings_used / limit) * 100)}%` }} /></div>}
        </div>
        {paid && <Link href="/owner/plans" className="btn-outline">See premium plans</Link>}
      </div>
      {(d.listings.rejected > 0 || d.listings.draft > 0 || d.listings.expired > 0) && (
        <div className="card mt-4 space-y-1 p-5 text-sm">
          <p className="font-semibold">Needs your attention</p>
          {d.listings.rejected > 0 && <p>• {d.listings.rejected} listing(s) were rejected — <Link className="text-brand-700 underline" href="/owner/listings?status=rejected">see why and fix</Link></p>}
          {d.listings.draft > 0 && <p>• {d.listings.draft} draft(s) not submitted yet — <Link className="text-brand-700 underline" href="/owner/listings?status=draft">finish them</Link></p>}
          {d.listings.expired > 0 && <p>• {d.listings.expired} listing(s) expired — <Link className="text-brand-700 underline" href="/owner/listings?status=expired">renew</Link></p>}
        </div>
      )}
      <SuggestionBox source="web_account" signedIn className="mt-6 max-w-2xl" />
    </>
  );
}
