import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { dateIN, inr } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { PageHeader, Stat, StatusBadge } from "@/components/dash/Shell";
import { Pager, Tabs } from "@/components/admin/Tabs";

type P = { id: number; status: string; amount_total: number; tax: number; discount: number; gateway: string; gateway_payment_id: string | null; failure_reason: string | null; paid_at: string | null; created_at: string;
  user: { id: number; name: string; phone: string } | null; subscription: { plan: { code: string; name: string } | null } | null; invoice: { id: number; number: string } | null };

export default async function AdminPayments({ searchParams }: { searchParams: Promise<{ status?: string; page?: string }> }) {
  const { can } = await requireStaff("payments.view");
  const { status = "captured", page } = await searchParams;
  const r = await apiGet<{ data: P[]; meta: { total: number; last_page: number; captured_count: number; revenue: number; gst_collected: number } }>("admin/payments", { auth: true, searchParams: { status, page } });
  return (
    <>
      <PageHeader title="Payments" />
      <div className="mb-4 grid grid-cols-3 gap-3"><Stat label="Paid orders" value={r.meta.captured_count} /><Stat label="Revenue" value={inr(r.meta.revenue)} /><Stat label="GST collected" value={inr(r.meta.gst_collected)} /></div>
      <Tabs items={[["captured", "Paid"], ["created", "Started"], ["failed", "Failed"], ["refunded", "Refunded"]]} current={status} />
      <div className="overflow-x-auto" tabIndex={0} role="region" aria-label="Table"><table className="card w-full min-w-[760px] text-sm">
        <thead className="bg-ink-100 text-left text-xs uppercase text-ink-700"><tr><th className="p-3">Date</th><th className="p-3">User</th><th className="p-3">Plan</th><th className="p-3">Amount</th><th className="p-3">Status</th><th className="p-3">Invoice</th><th className="p-3"></th></tr></thead>
        <tbody>{r.data.map((p) => (
          <tr key={p.id} className="border-t border-ink-100">
            <td className="p-3">{dateIN(p.paid_at ?? p.created_at, true)}</td>
            <td className="p-3">{p.user?.name}<span className="block text-xs text-ink-500">+{p.user?.phone}</span></td>
            <td className="p-3">{p.subscription?.plan?.name}</td>
            <td className="p-3 font-semibold">{inr(p.amount_total)}{p.discount > 0 && <span className="block text-xs text-ink-500">−{inr(p.discount)} coupon</span>}</td>
            <td className="p-3"><StatusBadge status={p.status} />{p.failure_reason && <span className="block text-xs text-ink-500">{p.failure_reason}</span>}</td>
            <td className="p-3">{p.invoice ? <a className="text-brand-700 underline" href={`/api/proxy/v1/billing/invoices/${p.invoice.id}/pdf`}>{p.invoice.number}</a> : "—"}</td>
            <td className="p-3">{p.status === "captured" && can("payments.refund") && <Action path={`admin/payments/${p.id}/refund`} label="Refund…" prompt={{ field: "reason", question: `Refund ${inr(p.amount_total)}? Enter a reason.`, min: 5 }} className="btn-ghost px-2 py-1 text-xs text-red-700" />}</td>
          </tr>
        ))}</tbody>
      </table></div>
      <Pager page={Number(page ?? 1)} last={r.meta.last_page} base={`/admin/payments?status=${status}`} />
    </>
  );
}
