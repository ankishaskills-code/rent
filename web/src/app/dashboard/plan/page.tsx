import Link from "next/link";
import { apiGet } from "@/lib/api";
import { dateIN } from "@/lib/format";
import type { Plan } from "@/lib/types";
import { EmptyState, PageHeader, Stat } from "@/components/dash/Shell";
import { Checkout } from "@/components/owner/Checkout";
import { CompleteProfileBox } from "./CompleteProfileBox";
import { getTx } from "@/lib/tx";

type Access = {
  all_free?: boolean; profile_complete: boolean; missing_fields: string[]; free_total: number; free_left: number; plan_credits_left: number;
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
  const { t, hi } = await getTx();

  return (
    <>
      {a.all_free ? (
        <PageHeader title={t("Unlocked contacts", "खोले गए नंबर")} sub={t("Owners' phone numbers, WhatsApp and addresses are free right now. Listings you open stay open.", "अभी मालिकों के फ़ोन नंबर, व्हाट्सऐप और पता देखना मुफ़्त है। जो प्रॉपर्टी आप खोलते हैं, वह खुली रहती है।")} />
      ) : (
        <PageHeader title={t("Contact plan", "कॉन्टैक्ट प्लान")} sub={t("Unlock owners' phone numbers, WhatsApp and exact addresses. An unlocked listing stays unlocked.", "मालिकों के फ़ोन नंबर, व्हाट्सऐप और सही पते अनलॉक करें। एक बार अनलॉक हुई प्रॉपर्टी खुली ही रहती है।")} />
      )}
      {!a.all_free && <div className="mb-6 grid gap-3 sm:grid-cols-3">
        <Stat label={t("Free unlocks left", "बाकी मुफ़्त अनलॉक")} value={hi ? `${a.free_total} में से ${a.free_left}` : `${a.free_left} of ${a.free_total}`} />
        <Stat label={t("Plan credits left", "बाकी प्लान क्रेडिट")} value={a.plan_credits_left} hint={a.plans[0] ? (hi ? `${a.plans[0].name}, ${dateIN(a.plans[0].ends_at, false, true)} तक मान्य` : `${a.plans[0].name}, valid till ${dateIN(a.plans[0].ends_at)}`) : t("No active plan", "कोई सक्रिय प्लान नहीं")} />
        <Stat label={t("Listings unlocked", "अनलॉक की गई प्रॉपर्टी")} value={a.unlocked.length} />
      </div>}

      {!a.profile_complete ? (
        <CompleteProfileBox missing={a.missing_fields} />
      ) : a.all_free ? null : tenantPlans.length === 0 ? (
        <EmptyState title={t("No plans on sale right now", "अभी कोई प्लान उपलब्ध नहीं है")} text={t("Please check again later.", "कृपया बाद में देखें।")} />
      ) : (
        <section className="mb-8">
          <h2 className="mb-3 text-lg font-bold">{t("Buy more unlocks", "और अनलॉक ख़रीदें")}</h2>
          <Checkout plans={tenantPlans} listings={[]} next={next} />
        </section>
      )}

      <section>
        <h2 className="mb-3 text-lg font-bold">{t("Listings you have unlocked", "आपकी अनलॉक की गई प्रॉपर्टी")}</h2>
        {a.unlocked.length === 0 ? (
          <EmptyState icon="phone" title={t("Nothing unlocked yet", "अभी कुछ अनलॉक नहीं किया")} text={t("Open a listing and tap “Unlock owner contact”.", "कोई प्रॉपर्टी खोलें और “मालिक का नंबर देखें” दबाएँ।")} action={<Link href="/search" className="btn-primary">{t("Browse listings", "प्रॉपर्टी देखें")}</Link>} />
        ) : (
          <ul className="card divide-y divide-ink-100">
            {a.unlocked.map((u) => (
              <li key={u.id} className="flex flex-wrap items-center justify-between gap-2 p-3">
                <div className="min-w-0">
                  {u.is_live ? <Link href={u.url_path} className="block truncate font-medium hover:text-brand-700">{u.title}</Link> : <p className="truncate font-medium text-ink-500">{u.title} {t("(no longer listed)", "(अब लिस्ट में नहीं)")}</p>}
                  <p className="text-xs text-ink-500">{u.locality ?? ""} · {t("unlocked", "अनलॉक")} {dateIN(u.unlocked_at, false, hi)} · {u.source === "free" || u.source === "launch" ? t("free unlock", "मुफ़्त अनलॉक") : t("plan credit", "प्लान क्रेडिट")}</p>
                </div>
                {u.is_live && <Link href={u.url_path} className="btn-outline px-3 py-1.5 text-xs">{t("View contact", "नंबर देखें")}</Link>}
              </li>
            ))}
          </ul>
        )}
      </section>
    </>
  );
}
