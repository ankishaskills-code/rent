import { apiGet } from "@/lib/api";
import type { OwnerProperty } from "@/lib/owner-types";
import type { Plan } from "@/lib/types";
import { EmptyState, PageHeader } from "@/components/dash/Shell";
import { getPaidPlans } from "@/lib/catalog";
import { Checkout } from "@/components/owner/Checkout";

export default async function PlansPage({ searchParams }: { searchParams: Promise<{ listing?: string }> }) {
  const { listing } = await searchParams;
  if (!(await getPaidPlans())) {
    return (<><PageHeader title="Premium plans" /><EmptyState icon="star" title="Everything is free right now" text="There are no paid plans at the moment. Your listings already get the full photo and listing limits." /></>);
  }
  const [plans, props] = await Promise.all([
    apiGet<{ data: Plan[] }>("plans", { revalidate: 300 }),
    apiGet<{ data: OwnerProperty[] }>("owner/properties", { auth: true }),
  ]);
  const eligible = props.data.filter((p) => ["active", "pending", "paused"].includes(p.status))
    .map((p) => ({ id: p.id, title: p.title, status: p.status, is_premium: p.is_premium, is_featured: p.is_featured }));
  return (<><PageHeader title="Premium plans" sub="Get more photos, video, priority placement and analytics." /><Checkout plans={plans.data.filter((p) => p.scope !== "tenant")} listings={eligible} preselect={listing} /></>);
}
