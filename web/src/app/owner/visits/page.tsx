import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { VisitList, type VisitRow } from "@/components/dash/VisitList";

export default async function OwnerVisits() {
  const r = await apiGet<{ data: VisitRow[] }>("owner/visits", { auth: true });
  return (<><PageHeader title="Visit requests" sub="Confirming a visit shares the address you entered with that tenant." /><VisitList rows={r.data} as="owner" /></>);
}
