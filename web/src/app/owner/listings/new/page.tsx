import { wizardData } from "@/lib/owner-data";
import { PageHeader } from "@/components/dash/Shell";
import { ListingWizard } from "@/components/owner/ListingWizard";

export default async function NewListing() {
  const d = await wizardData();
  return (<><PageHeader title="Add a listing" sub="Free plan: 3 live listings with up to 5 photos each." /><ListingWizard initial={null} {...d} /></>);
}
