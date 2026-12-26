import Link from "next/link";
import { notFound } from "next/navigation";
import { requireStaff } from "@/lib/admin";
import { ApiError, apiGet, apiGetOrNull } from "@/lib/api";
import { wizardData } from "@/lib/owner-data";
import type { OwnerProperty } from "@/lib/owner-types";
import { PageHeader } from "@/components/dash/Shell";
import { ListingWizard } from "@/components/owner/ListingWizard";

type U = { id: number; name: string | null; phone: string; roles: string[] };

/** Continue a draft listing staff started for an owner. Only drafts can be opened here. */
export default async function AdminEditListingForOwner({ params, searchParams }: { params: Promise<{ id: string; pid: string }>; searchParams: Promise<{ step?: string }> }) {
  await requireStaff("listings.manage");
  const { id, pid } = await params;
  const { step } = await searchParams;
  if (!/^\d+$/.test(id) || !/^[0-9a-z]{26}$/i.test(pid)) notFound();
  const [u, p, d] = await Promise.all([apiGetOrNull<{ data: U }>(`admin/users/${id}`, { auth: true }), apiGet<{ data: OwnerProperty }>(`admin/assist/properties/${pid}`, { auth: true }).catch((e) => { if (e instanceof ApiError && (e.status === 403 || e.status === 404)) return null; throw e; }), wizardData()]);
  if (!u) notFound();
  const name = u.data.name ?? `+${u.data.phone}`;
  if (!p) {
    return (
      <>
        <PageHeader title="This listing is no longer a draft" sub={`After it is submitted only ${name} can edit it. You can still review it under Listings.`} />
        <div className="flex gap-2"><Link href="/admin/listings?status=pending" className="btn-primary">Open Listings</Link><Link href={`/admin/users/${id}`} className="btn-outline">Back to {name}</Link></div>
      </>
    );
  }
  return (
    <>
      <PageHeader title={`Listing for ${name}`} sub={p.data.title} />
      <ListingWizard key={p.data.id} initial={p.data} {...d} citySlug={p.data.city.slug} startStep={Number(step ?? 0)} roles={u.data.roles} paidPlans={false} assist={{ ownerId: u.data.id, ownerName: name }} />
    </>
  );
}
