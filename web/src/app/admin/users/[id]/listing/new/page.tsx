import { notFound } from "next/navigation";
import { requireStaff } from "@/lib/admin";
import { apiGetOrNull } from "@/lib/api";
import { wizardData } from "@/lib/owner-data";
import { PageHeader } from "@/components/dash/Shell";
import { ListingWizard } from "@/components/owner/ListingWizard";

type U = { id: number; name: string | null; phone: string; status: string; roles: string[] };

/** Staff post a listing for an owner from the details they sent on WhatsApp. */
export default async function AdminNewListingForOwner({ params }: { params: Promise<{ id: string }> }) {
  await requireStaff("listings.manage");
  const { id } = await params;
  if (!/^\d+$/.test(id)) notFound();
  const [r, d] = await Promise.all([apiGetOrNull<{ data: U }>(`admin/users/${id}`, { auth: true }), wizardData()]);
  if (!r) notFound();
  const u = r.data;
  const name = u.name ?? `+${u.phone}`;
  if (u.status !== "active" || !u.roles.some((x) => ["owner", "pg_owner", "agent"].includes(x))) {
    return <PageHeader title="Can't post a listing" sub={`${name} is not an active owner, PG owner or dealer.`} />;
  }
  return (
    <>
      <PageHeader title={`New listing for ${name}`} sub={`The listing will belong to ${name} (+${u.phone}). It is saved as a draft at each step; submit it at the end for the usual review.`} />
      <ListingWizard initial={null} {...d} roles={u.roles} paidPlans={false} assist={{ ownerId: u.id, ownerName: name }} />
    </>
  );
}
