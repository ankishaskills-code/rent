import { wizardData } from "@/lib/owner-data";
import { getPaidPlans } from "@/lib/catalog";
import { getMe } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { ListingWizard } from "@/components/owner/ListingWizard";

export default async function NewListing() {
  const paid = await getPaidPlans();
  const [d, me] = await Promise.all([wizardData(), getMe()]);
  return (<><PageHeader title="Add a listing" sub={paid ? "Free plan: 3 live listings with up to 5 photos each." : "Free: up to 25 live listings with up to 15 photos each."} /><ListingWizard initial={null} {...d} roles={me?.roles ?? []} paidPlans={paid} /></>);
}
