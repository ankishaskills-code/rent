import { notFound } from "next/navigation";
import { getPaidPlans } from "@/lib/catalog";
import { apiGetOrNull } from "@/lib/api";
import { wizardData } from "@/lib/owner-data";
import type { OwnerProperty } from "@/lib/owner-types";
import { PageHeader } from "@/components/dash/Shell";
import { ListingWizard } from "@/components/owner/ListingWizard";

export default async function EditListing({ params, searchParams }: { params: Promise<{ id: string }>; searchParams: Promise<{ step?: string }> }) {
  const { id } = await params;
  const { step } = await searchParams;
  if (!/^[0-9a-z]{26}$/.test(id)) notFound();
  const [r, d] = await Promise.all([apiGetOrNull<{ data: OwnerProperty }>(`owner/properties/${id}`, { auth: true }), wizardData()]);
  if (!r) notFound();
  return (<><PageHeader title="Edit listing" sub={r.data.title} /><ListingWizard key={r.data.id} initial={r.data} {...d} citySlug={r.data.city.slug} startStep={Number(step ?? 0)} paidPlans={await getPaidPlans()} /></>);
}
