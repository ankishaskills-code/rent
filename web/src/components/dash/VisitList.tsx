import Link from "next/link";
import { dateIN } from "@/lib/format";
import { Action } from "./Action";
import { RescheduleButton } from "./RescheduleButton";
import { EmptyState, StatusBadge } from "./Shell";

export type VisitRow = { id: number; status: string; preferred_at: string; confirmed_at: string | null; note: string | null;
  with: { display_name: string; role: string }; property: { id: string; title: string; url_path: string }; address: string | null; address_locked?: boolean };

export function VisitList({ rows, as }: { rows: VisitRow[]; as: "tenant" | "owner" }) {
  if (!rows.length) return <EmptyState icon="calendar" title="No visits yet" text={as === "tenant" ? "Request a visit from any listing page." : "Visit requests from tenants will appear here."} />;
  return (
    <ul className="space-y-3">
      {rows.map((v) => {
        const open = ["requested", "confirmed", "rescheduled"].includes(v.status);
        const when = v.confirmed_at ?? v.preferred_at;
        const past = new Date(when) < new Date();
        return (
          <li key={v.id} className="card p-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-2"><StatusBadge status={v.status} /><span className="font-semibold">{dateIN(when, true)}</span></div>
              <span className="text-sm text-ink-500">{as === "tenant" ? "Owner" : "Tenant"}: {v.with.display_name}</span>
            </div>
            <Link href={v.property.url_path} className="mt-1 block font-medium hover:text-brand-700">{v.property.title}</Link>
            {v.note && <p className="text-sm text-ink-500">Note: {v.note}</p>}
            {v.address && <p className="mt-2 rounded-lg bg-brand-50 p-2 text-sm"><strong>Address:</strong> {v.address}</p>}
            {v.address_locked && <p className="mt-2 rounded-lg bg-accent-500/10 p-2 text-sm">The owner confirmed. <Link href={v.property.url_path} className="font-semibold text-brand-700 hover:underline">Unlock the owner contact</Link> to see the exact address.</p>}
            {open && (
              <div className="mt-3 flex flex-wrap gap-2">
                {as === "owner" && v.status === "requested" && <Action path={`visits/${v.id}`} method="PATCH" body={{ status: "confirmed" }} label="Confirm" className="btn-primary px-3 py-1.5 text-xs" />}
                {as === "owner" && !past && <RescheduleButton id={v.id} />}
                {as === "owner" && past && <Action path={`visits/${v.id}`} method="PATCH" body={{ status: "completed" }} label="Mark completed" />}
                <Action path={`visits/${v.id}`} method="PATCH" body={{ status: "cancelled" }} label="Cancel visit" confirm="Cancel this visit?" className="btn-ghost px-3 py-1.5 text-xs text-red-700" />
              </div>
            )}
          </li>
        );
      })}
    </ul>
  );
}
