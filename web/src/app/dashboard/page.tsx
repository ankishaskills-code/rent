import Link from "next/link";
import { apiGet, getMe } from "@/lib/api";
import { DEFAULT_CITY } from "@/lib/config";
import { PageHeader, Stat } from "@/components/dash/Shell";
import { getTx } from "@/lib/tx";
import { SuggestionBox } from "@/components/SuggestionBox";

type Counts = { saved: number; recently_viewed: number; open_enquiries: number; upcoming_visits: number; unread_messages: number; unread_notifications: number; roommate_requests: number };

export default async function DashboardHome() {
  const [me, c] = await Promise.all([getMe(), apiGet<{ data: Counts }>("dashboard", { auth: true }).then((r) => r.data)]);
  const { t } = await getTx();
  return (
    <>
      <PageHeader title={`${t("Namaste", "नमस्ते")}${me?.name ? `, ${me.name.split(" ")[0]}` : ""} 👋`} sub={t("Everything about your home search in one place.", "घर की खोज से जुड़ी हर चीज़ एक जगह।")} />
      <div className="grid grid-cols-2 gap-3 md:grid-cols-3">
        <Stat label={t("Unread messages", "बिना पढ़े संदेश")} value={c.unread_messages} href="/dashboard/messages" />
        <Stat label={t("Saved places", "सेव की गई जगहें")} value={c.saved} href="/dashboard/saved" />
        <Stat label={t("Open enquiries", "खुली पूछताछ")} value={c.open_enquiries} href="/dashboard/enquiries" />
        <Stat label={t("Upcoming visits", "आने वाली विज़िट")} value={c.upcoming_visits} href="/dashboard/visits" />
        <Stat label={t("Roommate requests", "रूममेट अनुरोध")} value={c.roommate_requests} href="/dashboard/roommate" />
        <Stat label={t("Notifications", "सूचनाएँ")} value={c.unread_notifications} href="/dashboard/notifications" />
      </div>
      <div className="mt-6 grid gap-4 md:grid-cols-2">
        <Link href={`/${DEFAULT_CITY}/property-for-rent`} className="card p-5 hover:border-brand-200"><p className="font-semibold">{t("Continue searching →", "खोज जारी रखें →")}</p><p className="mt-1 text-sm text-ink-500">{t("Rooms, flats, PGs and hostels in Lakhimpur Kheri.", "लखीमपुर खीरी में कमरे, फ़्लैट, पीजी और हॉस्टल।")}</p></Link>
        <Link href="/dashboard/roommate" className="card p-5 hover:border-brand-200"><p className="font-semibold">{t("Find a roommate →", "रूममेट खोजें →")}</p><p className="mt-1 text-sm text-ink-500">{t("See compatible people and the reasons behind each score.", "मेल खाते लोग और हर स्कोर की वजह देखें।")}</p></Link>
      </div>
      <SuggestionBox source="web_account" signedIn className="mt-6 max-w-2xl" />
    </>
  );
}
