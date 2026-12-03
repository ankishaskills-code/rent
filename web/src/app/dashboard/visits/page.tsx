import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { VisitList, type VisitRow } from "@/components/dash/VisitList";

export default async function MyVisits() {
  const r = await apiGet<{ data: VisitRow[] }>("visits", { auth: true });
  return (<><PageHeader title="My visits" sub="The exact address appears here once the owner confirms." /><VisitList rows={r.data} as="tenant" /></>);
}
