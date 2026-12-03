import Link from "next/link";
import { notFound } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";
import type { OwnerProperty } from "@/lib/owner-types";
import { PageHeader } from "@/components/dash/Shell";
import { RoomsManager } from "@/components/owner/RoomsManager";

export default async function RoomsPage({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-z]{26}$/.test(id)) notFound();
  const p = await apiGetOrNull<{ data: OwnerProperty }>(`owner/properties/${id}`, { auth: true });
  if (!p) notFound();
  if (!["pg", "hostel", "coliving"].includes(p.data.category.group)) {
    return <><PageHeader title="Rooms & beds" /><p className="card p-5 text-sm">Rooms and beds apply to PG, hostel and co-living listings only.</p></>;
  }
  const rooms = await apiGetOrNull<{ data: never[]; meta: { beds_total: number | null; beds_available: number | null; rent_from: number | null } }>(`owner/properties/${id}/rooms`, { auth: true });
  return (
    <>
      <PageHeader title="Rooms & beds" sub={p.data.title} action={<Link href={`/owner/listings/${id}/edit?step=4`} className="btn-outline">Review & submit →</Link>} />
      <RoomsManager propertyId={id} initial={rooms?.data ?? []} initialMeta={rooms?.meta ?? { beds_total: 0, beds_available: 0, rent_from: null }} />
    </>
  );
}
