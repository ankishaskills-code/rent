import Link from "next/link";
import { apiGet } from "@/lib/api";
import { dateIN } from "@/lib/format";
import type { Plan } from "@/lib/types";
import { EmptyState, PageHeader, Stat } from "@/components/dash/Shell";
import { Checkout } from "@/components/owner/Checkout";
import { CompleteProfileBox } from "./CompleteProfileBox";

type Access = {
  profile_complete: boolean; missing_fields: string[]; free_total: number; free_left: number; plan_credits_left: number;
  plans: { code: string; name: string; credits_left: number; credits_total: number; ends_at: string }[];
  unlocked: { id: string; title: string; url_path: string; locality: string | null; is_live: boolean; source: string; unlocked_at: string }[];
};

const safeNext = (raw?: string) => (raw && raw.startsWith("/") && !raw.startsWith("//") && !raw.startsWith("/\\") ? raw : undefined);

export default async function TenantPlanPage({ searchParams }: { searchParams: Promise<{ next?: string }> }) {
  const next = safeNext((await searchParams).next);
  const [plans, access] = await Promise.all([
    apiGet<{ data: Plan[] }>("plans", { revalidate: 300 }),
    apiGet<{ data: Access }>("me/contact-access", { auth: true }),
  ]);
  const a = access.data;
  const tenantPlans = plans.data.filter((p) => p.scope === "tenant");

  return (
    <>
      <PageHeader title="Contact plan" sub="Unlock owners' phone numbers, WhatsApp and exact addresses. An unlocked listing stays unlocked." />
      <div className="mb-6 grid gap-3 sm:grid-cols-3">
        <Stat label="Free unlocks left" value={`${a.free_left} of ${a.free_total}`} />
        <Stat label="Plan credits left" value={a.plan_credits_left} hint={a.plans[0] ? `${a.plans[0].name}, valid till ${dateIN(a.plans[0].ends_at)}` : "No active plan"} />
        <Stat label="Listings unlocked" value={a.unlocked.length} />
      </div>

      {!a.profile_complete ? (
        <CompleteProfileBox missing={a.missing_fields} />
      ) : tenantPlans.length === 0 ? (
        <EmptyState title="No plans on sale right now" text="Please check again later." />
      ) : (
        <section className="mb-8">
          <h2 className="mb-3 text-lg font-bold">Buy more unlocks</h2>
          <Checkout plans={tenantPlans} listings={[]} next={next} />
        </section>
      )}

      <section>
        <h2 className="mb-3 text-lg font-bold">Listings you have unlocked</h2>
        {a.unlocked.length === 0 ? (
          <EmptyState icon="phone" title="Nothing unlocked yet" text="Open a listing and tap “Unlock owner contact”." action={<Link href="/search" className="btn-primary">Browse listings</Link>} />
        ) : (
          <ul className="card divide-y divide-ink-100">
            {a.unlocked.map((u) => (
              <li key={u.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
                <div className="min-w-0">
                  {u.is_live ? <Link href={u.url_path} className="block truncate font-medium hover:text-brand-700">{u.title}</Link> : <p className="truncate font-medium text-ink-500">{u.title} (no longer listed)</p>}
                  <p className="text-xs text-ink-500">{u.locality ?? ""} · unlocked {dateIN(u.unlocked_at)} · {u.source === "free" ? "free unlock" : "plan credit"}</p>
                </div>
                {u.is_live && <Link href={u.url_path} className="btn-outline px-3 py-1.5 text-xs">View contact</Link>}
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
