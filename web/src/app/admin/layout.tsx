import type { Metadata } from "next";
import { requireStaff } from "@/lib/admin";
import { Shell, type NavItem } from "@/components/dash/Shell";
import { apiGet } from "@/lib/api";

export const metadata: Metadata = { title: "Admin", robots: { index: false } };

const NAV: (NavItem & { perm: string })[] = [
  { href: "/admin", label: "Dashboard", icon: "grid", perm: "dashboard.view" },
  { href: "/admin/analytics", label: "Analytics", icon: "chart", perm: "dashboard.view" },
  { href: "/admin/listings", label: "Listings", icon: "building", perm: "listings.approve" },
  { href: "/admin/reports", label: "Reports", icon: "flag", perm: "reports.view" },
  { href: "/admin/help", label: "Help & suggestions", icon: "chat", perm: "reports.view" },
  { href: "/admin/verifications", label: "Verification", icon: "shield", perm: "verifications.view" },
  { href: "/admin/users", label: "Users", icon: "users", perm: "users.view" },
  { href: "/admin/localities", label: "Localities", icon: "pin", perm: "locations.manage" },
  { href: "/admin/roommates", label: "Roommates", icon: "user-plus", perm: "roommates.view" },
  { href: "/admin/enquiries", label: "Enquiries", icon: "chat", perm: "enquiries.view" },
  { href: "/admin/payments", label: "Payments", icon: "rupee", perm: "payments.view" },
  { href: "/admin/plans", label: "Plans", icon: "star", perm: "plans.manage" },
  { href: "/admin/coupons", label: "Coupons", icon: "check", perm: "coupons.manage" },
  { href: "/admin/categories", label: "Categories", icon: "list", perm: "categories.manage" },
  { href: "/admin/pages", label: "CMS pages", icon: "list", perm: "pages.manage" },
  { href: "/admin/banners", label: "Banners", icon: "map", perm: "banners.manage" },
  { href: "/admin/seo", label: "SEO", icon: "search", perm: "seo.manage" },
  { href: "/admin/outreach", label: "WhatsApp outreach", icon: "chat", perm: "notifications.send" },
  { href: "/admin/broadcast", label: "Announcements", icon: "chat", perm: "notifications.send" },
  { href: "/admin/settings", label: "Settings", icon: "filter", perm: "settings.manage" },
  { href: "/admin/roles", label: "Roles", icon: "shield", perm: "roles.manage" },
  { href: "/admin/audit", label: "Audit log", icon: "list", perm: "audit.view" },
];

export default async function AdminLayout({ children }: { children: React.ReactNode }) {
  const { can } = await requireStaff();
  const s = (await apiGet<{ data: { properties: { pending_approval: number }; open_reports: number; new_contact_messages?: number; pending_verifications: number; pending_localities: number } }>("admin/stats", { auth: true })).data;
  const badges: Record<string, number> = { "/admin/listings": s.properties.pending_approval, "/admin/reports": s.open_reports, "/admin/help": s.new_contact_messages ?? 0, "/admin/verifications": s.pending_verifications, "/admin/localities": s.pending_localities };
  return <Shell title="Admin" nav={NAV.filter((n) => can(n.perm)).map(({ perm: _p, ...n }) => ({ ...n, badge: badges[n.href] }))}>{children}</Shell>;
}
