import { apiGet } from "@/lib/api";
import { inr } from "@/lib/format";
import { PageHeader, Stat } from "@/components/dash/Shell";

type S = {
  users: { total: number; tenants: number; owners: number; suspended: number; deletion_requested: number; new_7_days: number };
  properties: { total: number; active: number; pending_approval: number; suspended: number; possible_duplicates: number };
  reported_listings: number; open_reports: number; pending_verifications: number; pending_localities: number;
  enquiries: { total: number; last_7_days: number }; roommate_profiles: number; premium_subscriptions: number; revenue: { total: number; this_month: number };
};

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
      <h2 className="mb-2 mt-6 text-sm font-semibold text-ink-500">Marketplace</h2>
      <div className="grid grid-cols-2 gap-3 md:grid-cols-4">
        <Stat label="Total users" value={s.users.total} hint={`+${s.users.new_7_days} this week`} href="/admin/users" />
        <Stat label="Tenants" value={s.users.tenants} /><Stat label="Owners / PG / agents" value={s.users.owners} />
        <Stat label="Suspended users" value={s.users.suspended} hint={`${s.users.deletion_requested} deletion requests`} />
        <Stat label="Total listings" value={s.properties.total} /><Stat label="Live listings" value={s.properties.active} />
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
