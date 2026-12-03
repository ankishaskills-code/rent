import { apiGet } from "@/lib/api";
import type { PropertyCard as Card } from "@/lib/types";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { PropertyCard } from "@/components/PropertyCard";

export default async function RecentPage() {
  const r = await apiGet<{ data: Card[] }>("recently-viewed", { auth: true });
  return (
    <>
      <PageHeader title="Recently viewed" />
      {r.data.length === 0 ? <EmptyState icon="list" title="No history yet" text="Listings you open will appear here." /> : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">{r.data.map((p) => <PropertyCard key={p.id} p={p} />)}</div>
      )}
    </>
  );
}
