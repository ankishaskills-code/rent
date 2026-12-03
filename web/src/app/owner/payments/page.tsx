import { apiGet } from "@/lib/api";
import { dateIN, inr } from "@/lib/format";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";

type Pay = { id: number; status: string; failure_reason: string | null; plan: { code: string; name: string } | null; listing: { id: string; title: string } | null;
  total: number; paid_at: string | null; created_at: string; invoice: { id: number; number: string } | null; subscription: { status: string; starts_at: string | null; ends_at: string | null } | null };
type Sub = { id: number; plan: { name: string }; status: string; is_current: boolean; listing: { title: string } | null; starts_at: string; ends_at: string };

export default async function PaymentsPage() {
  const [pays, subs] = await Promise.all([apiGet<{ data: Pay[] }>("billing/payments", { auth: true }), apiGet<{ data: Sub[] }>("billing/subscriptions", { auth: true })]);
  const current = subs.data.filter((s) => s.is_current);
  return (
    <>
      <PageHeader title="Payments & invoices" />
      {current.length > 0 && (
        <section className="mb-6"><h2 className="mb-2 text-sm font-semibold text-ink-500">Active plans</h2>
          <ul className="grid gap-3 sm:grid-cols-2">{current.map((s) => <li key={s.id} className="card p-4"><p className="font-semibold">{s.plan.name}</p><p className="text-sm text-ink-500">{s.listing?.title ?? "Whole account"}</p><p className="text-sm">Until {dateIN(s.ends_at)}</p></li>)}</ul>
        </section>
      )}
      {pays.data.length === 0 ? <EmptyState icon="rupee" title="No payments yet" /> : (
        <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table">
          <table className="card w-full min-w-[640px] text-sm">
            <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">Date</th><th className="p-3">Plan</th><th className="p-3">Amount</th><th className="p-3">Status</th><th className="p-3">Invoice</th></tr></thead>
            <tbody>
              {pays.data.map((p) => (
                <tr key={p.id} className="border-t border-ink-100">
                  <td className="p-3">{dateIN(p.paid_at ?? p.created_at)}</td>
                  <td className="p-3">{p.plan?.name}<span className="block text-xs text-ink-500">{p.listing?.title}</span></td>
                  <td className="p-3 font-semibold">{inr(p.total)}</td>
                  <td className="p-3"><StatusBadge status={p.status} />{p.failure_reason && p.status === "failed" && <span className="block text-xs text-ink-500">{p.failure_reason}</span>}</td>
                  <td className="p-3">{p.invoice ? <a className="text-brand-700 underline" href={`/api/proxy/v1/billing/invoices/${p.invoice.id}/pdf`}>{p.invoice.number}</a> : "—"}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </>
  );
}
