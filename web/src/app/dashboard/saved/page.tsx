import Link from "next/link";
import { apiGet } from "@/lib/api";
import { DEFAULT_CITY } from "@/lib/config";
import type { PropertyCard as Card } from "@/lib/types";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { PropertyCard } from "@/components/PropertyCard";

type Row = { saved_at: string; available: boolean; property: Card | { id: string; title: string; status: string } };

export default async function SavedPage() {
  const r = await apiGet<{ data: Row[] }>("favourites", { auth: true });
  return (
    <>
      <PageHeader title="Saved places" sub="We'll notify you when a saved PG has a bed free again." />
      {r.data.length === 0 ? (
        <EmptyState icon="heart" title="Nothing saved yet" text="Tap ♡ Save on any listing to keep it here." action={<Link href={`/${DEFAULT_CITY}/property-for-rent`} className="btn-primary mt-2">Browse listings</Link>} />
      ) : (
        <div className="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
          {r.data.map((row) => row.available ? (
            <PropertyCard key={row.property.id} p={row.property as Card} />
          ) : (
            <div key={row.property.id} className="card flex flex-col justify-between gap-3 p-4">
              <div><StatusBadge status={(row.property as { status: string }).status} /><p className="mt-2 font-semibold">{row.property.title}</p><p className="text-sm text-ink-500">No longer available.</p></div>
              <Action path={`favourites/${row.property.id}`} method="DELETE" label="Remove" />
            </div>
          ))}
        </div>
      )}
    </>
  );
}
