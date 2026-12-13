import type { Metadata } from "next";
import { apiGet } from "@/lib/api";
import { isOwnerRole, requireUser } from "@/lib/guard";
import { Action } from "@/components/dash/Action";
import { Shell } from "@/components/dash/Shell";

export const metadata: Metadata = { robots: { index: false } };

export default async function OwnerLayout({ children }: { children: React.ReactNode }) {
  const me = await requireUser("/owner");
  if (!isOwnerRole(me)) {
    return (
      <div className="container-page py-12">
        <div className="card mx-auto max-w-xl p-8 text-center">
          <h1 className="text-2xl font-bold">List your property on RentMyGhar</h1>
          <p className="mt-2 text-ink-700">Add an owner profile to your account. You can still search and chat as a tenant.</p>
          <div className="mt-6 flex flex-wrap justify-center gap-3">
            <Action path="me/roles" body={{ role: "owner" }} label="I own a home / flat / room" className="btn-primary" />
            <Action path="me/roles" body={{ role: "pg_owner" }} label="I run a PG / hostel" className="btn-outline" />
            <Action path="me/roles" body={{ role: "agent" }} label="I'm an agent" className="btn-ghost" />
          </div>
        </div>
      </div>
    );
  }
  const d = (await apiGet<{ data: { enquiries: { new: number }; upcoming_visits: number; unread_messages: number } }>("owner/dashboard", { auth: true })).data;
  return (
    <Shell title="Owner" nav={[
      { href: "/owner", label: "Overview", icon: "home" },
      { href: "/owner/listings", label: "My listings", icon: "building" },
      { href: "/owner/listings/new", label: "Add listing", icon: "plus" },
      { href: "/owner/enquiries", label: "Enquiries", icon: "search", badge: d.enquiries.new },
      { href: "/dashboard/messages", label: "Messages", icon: "chat", badge: d.unread_messages },
      { href: "/owner/visits", label: "Visit requests", icon: "calendar", badge: d.upcoming_visits },
      { href: "/owner/plans", label: "Premium plans", icon: "star" },
      { href: "/owner/payments", label: "Payments & invoices", icon: "rupee" },
      { href: "/owner/verification", label: "Verification", icon: "shield" },
    ]}>
      {children}
    </Shell>
  );
}
