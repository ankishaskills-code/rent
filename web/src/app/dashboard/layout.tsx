import type { Metadata } from "next";
import Link from "next/link";
import { apiGet } from "@/lib/api";
import { isOwnerRole, requireUser } from "@/lib/guard";
import { Shell } from "@/components/dash/Shell";

export const metadata: Metadata = { robots: { index: false } };

type Counts = { saved: number; open_enquiries: number; upcoming_visits: number; unread_messages: number; unread_notifications: number; roommate_requests: number };

export default async function DashboardLayout({ children }: { children: React.ReactNode }) {
  const me = await requireUser("/dashboard");
  const c = (await apiGet<{ data: Counts }>("dashboard", { auth: true })).data;
  return (
    <Shell title="My account" nav={[
      { href: "/dashboard", label: "Overview", icon: "home" },
      { href: "/dashboard/messages", label: "Messages", icon: "chat", badge: c.unread_messages },
      { href: "/dashboard/saved", label: "Saved", icon: "heart", badge: 0 },
      { href: "/dashboard/alerts", label: "My alerts", icon: "star" },
      { href: "/dashboard/recent", label: "Recently viewed", icon: "list" },
      { href: "/dashboard/enquiries", label: "My enquiries", icon: "search" },
      { href: "/dashboard/visits", label: "Visits", icon: "calendar", badge: c.upcoming_visits },
      { href: "/dashboard/plan", label: "Contact plan", icon: "phone" },
      // Owners don't look for roommates; an account that is also a renter still sees it.
      ...(!isOwnerRole(me) || me.roles.includes("tenant") ? [{ href: "/dashboard/roommate", label: "Roommates", icon: "user-plus", badge: c.roommate_requests }] : []),
      { href: "/dashboard/notifications", label: "Notifications", icon: "star", badge: c.unread_notifications },
      { href: "/dashboard/profile", label: "Profile & settings", icon: "users" },
    ]} footer={isOwnerRole(me) ? <Link href="/owner" className="btn-accent w-full">Owner dashboard →</Link> : <Link href="/owner" className="block text-center text-xs text-ink-500 underline hover:text-brand-700">Own a place too? List it free</Link>}>
      {children}
    </Shell>
  );
}
