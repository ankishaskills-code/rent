import { apiGet } from "@/lib/api";
import type { PropertyCard as Card } from "@/lib/types";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { PropertyCard } from "@/components/PropertyCard";
import { getTx } from "@/lib/tx";

export default async function RecentPage() {
  const r = await apiGet<{ data: Card[] }>("recently-viewed", { auth: true });
  const { t } = await getTx();
  return (
    <>
      <PageHeader title={t("Recently viewed", "हाल में देखी गई")} />
      {r.data.length === 0 ? <EmptyState icon="list" title={t("No history yet", "अभी कुछ नहीं देखा")} text={t("Listings you open will appear here.", "आप जो प्रॉपर्टी खोलेंगे, वे यहाँ दिखेंगी।")} /> : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{r.data.map((p) => <PropertyCard key={p.id} p={p} />)}</div>
      )}
    </>
  );
}
