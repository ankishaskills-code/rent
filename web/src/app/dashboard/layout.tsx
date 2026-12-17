import type { Metadata } from "next";
import { getPaidPlans } from "@/lib/catalog";
import Link from "next/link";
import { apiGet } from "@/lib/api";
import { isOwnerRole, requireUser } from "@/lib/guard";
import { Shell } from "@/components/dash/Shell";
import { getTx } from "@/lib/tx";

export const metadata: Metadata = { robots: { index: false } };

type Counts = { saved: number; open_enquiries: number; upcoming_visits: number; unread_messages: number; unread_notifications: number; roommate_requests: number };

export default async function DashboardLayout({ children }: { children: React.ReactNode }) {
  const me = await requireUser("/dashboard");
  const c = (await apiGet<{ data: Counts }>("dashboard", { auth: true })).data;
  const { t } = await getTx();
  return (
    <Shell title={t("My account", "मेरा खाता")} nav={[
      { href: "/dashboard", label: t("Overview", "सारांश"), icon: "home" },
      { href: "/dashboard/messages", label: t("Messages", "संदेश"), icon: "chat", badge: c.unread_messages },
      { href: "/dashboard/saved", label: t("Saved", "सेव की गई"), icon: "heart", badge: 0 },
      { href: "/dashboard/alerts", label: t("My alerts", "मेरे अलर्ट"), icon: "star" },
      { href: "/dashboard/recent", label: t("Recently viewed", "हाल में देखी गई"), icon: "list" },
      { href: "/dashboard/enquiries", label: t("My enquiries", "मेरी पूछताछ"), icon: "search" },
      { href: "/dashboard/visits", label: t("Visits", "विज़िट"), icon: "calendar", badge: c.upcoming_visits },
      { href: "/dashboard/plan", label: (await getPaidPlans()) ? t("Contact plan", "कॉन्टैक्ट प्लान") : t("Unlocked contacts", "खोले गए नंबर"), icon: "phone" },
      // Owners (including renters who later listed a property) don't see roommate matching: keeps the menu simple.
      ...(!isOwnerRole(me) ? [{ href: "/dashboard/roommate", label: t("Roommates", "रूममेट"), icon: "user-plus", badge: c.roommate_requests }] : []),
      { href: "/dashboard/notifications", label: t("Notifications", "सूचनाएँ"), icon: "star", badge: c.unread_notifications },
      { href: "/dashboard/profile", label: t("Profile & settings", "प्रोफ़ाइल और सेटिंग"), icon: "users" },
    ]} footer={isOwnerRole(me) ? <Link href="/owner" className="btn-accent w-full">{t("Owner dashboard →", "मालिक डैशबोर्ड →")}</Link> : <Link href="/owner" className="block text-center text-xs text-ink-500 underline hover:text-brand-700">{t("Own a place too? List it free", "आपकी अपनी प्रॉपर्टी भी है? मुफ़्त में डालें")}</Link>}>
      {children}
    </Shell>
  );
}
