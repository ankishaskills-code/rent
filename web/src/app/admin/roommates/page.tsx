import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { relativeTime } from "@/lib/format";
import { Action } from "@/components/dash/Action";
import { EmptyState, PageHeader, StatusBadge } from "@/components/dash/Shell";
import { Tabs } from "@/components/admin/Tabs";

type R = { id: number; display_name: string; intro: string | null; gender: string; age: number; photo_url: string | null; status: string; moderation_reason: string | null; city: string; user: { id: number; name: string; phone: string; status: string } | null; updated_at: string };

export default async function AdminRoommates({ searchParams }: { searchParams: Promise<{ status?: string }> }) {
  const { can } = await requireStaff("roommates.view");
  const { status = "active" } = await searchParams;
  const r = await apiGet<{ data: R[] }>("admin/roommates", { auth: true, searchParams: { status } });
  return (
    <>
      <PageHeader title="Roommate profiles" />
      <Tabs items={[["active", "Active"], ["suspended", "Suspended"]]} current={status} />
      {r.data.length === 0 ? <EmptyState icon="users" title="No profiles" /> : (
        <ul className="grid gap-3 md:grid-cols-2">
          {r.data.map((p) => (
            <li key={p.id} className="card p-4">
              <div className="flex items-center gap-3">
                {p.photo_url ? /* eslint-disable-next-line @next/next/no-img-element */ <img src={p.photo_url} alt="" className="h-12 w-12 rounded-full object-cover" /> : <span className="grid h-12 w-12 place-items-center rounded-full bg-brand-100 font-bold">{p.display_name.charAt(0)}</span>}
                <div><p className="font-semibold">{p.display_name} <span className="text-sm font-normal text-ink-500">· {p.age} · {p.gender} · {p.city}</span></p><p className="text-xs text-ink-500">{p.user?.name} +{p.user?.phone} · {relativeTime(p.updated_at)}</p></div>
                <span className="ml-auto"><StatusBadge status={p.status} /></span>
              </div>
              {p.intro && <p className="mt-2 text-sm text-ink-700">{p.intro}</p>}
              {p.moderation_reason && <p className="mt-1 text-sm text-red-700">{p.moderation_reason}</p>}
              {can("roommates.moderate") && <div className="mt-3 flex flex-wrap gap-2">
                {p.status === "active"
                  ? <><Action path={`admin/roommates/${p.id}/status`} body={{ status: "suspended" }} label="Suspend…" prompt={{ field: "reason", question: "Reason (shown in the audit log)" }} className="btn-ghost px-3 py-1.5 text-xs text-red-700" />
                      {p.photo_url && <Action path={`admin/roommates/${p.id}/status`} body={{ status: "active", remove_photo: true }} label="Remove photo" />}</>
                  : <Action path={`admin/roommates/${p.id}/status`} body={{ status: "active" }} label="Reactivate" />}
              </div>}
            </li>
          ))}
        </ul>
      )}
    </>
  );
}
