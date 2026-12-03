import Link from "next/link";
import { apiGet, getMe } from "@/lib/api";
import { DEFAULT_CITY } from "@/lib/config";
import { PageHeader, Stat } from "@/components/dash/Shell";

type Counts = { saved: number; recently_viewed: number; open_enquiries: number; upcoming_visits: number; unread_messages: number; unread_notifications: number; roommate_requests: number };

export default async function DashboardHome() {
  const [me, c] = await Promise.all([getMe(), apiGet<{ data: Counts }>("dashboard", { auth: true }).then((r) => r.data)]);
  return (
    <>
      <PageHeader title={`Namaste${me?.name ? `, ${me.name.split(" ")[0]}` : ""} 👋`} sub="Everything about your home search in one place." />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        <Stat label="Unread messages" value={c.unread_messages} href="/dashboard/messages" />
        <Stat label="Saved places" value={c.saved} href="/dashboard/saved" />
        <Stat label="Open enquiries" value={c.open_enquiries} href="/dashboard/enquiries" />
        <Stat label="Upcoming visits" value={c.upcoming_visits} href="/dashboard/visits" />
        <Stat label="Roommate requests" value={c.roommate_requests} href="/dashboard/roommate" />
        <Stat label="Notifications" value={c.unread_notifications} href="/dashboard/notifications" />
      </div>
      <div className="mt-6 grid gap-4 md:grid-cols-2">
        <Link href={`/${DEFAULT_CITY}/property-for-rent`} className="card p-5 hover:border-brand-200"><p className="font-semibold">Continue searching →</p><p className="mt-1 text-sm text-ink-500">Rooms, flats, PGs and hostels in Lakhimpur Kheri.</p></Link>
        <Link href="/dashboard/roommate" className="card p-5 hover:border-brand-200"><p className="font-semibold">Find a roommate →</p><p className="mt-1 text-sm text-ink-500">See compatible people and the reasons behind each score.</p></Link>
      </div>
    </>
  );
}
