import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { VisitList, type VisitRow } from "@/components/dash/VisitList";
import { getTx } from "@/lib/tx";

export default async function MyVisits() {
  const r = await apiGet<{ data: VisitRow[] }>("visits", { auth: true });
  const { t } = await getTx();
  return (<><PageHeader title={t("My visits", "मेरी विज़िट")} sub={t("The exact address appears here once the owner confirms.", "मालिक के पक्का करने पर सही पता यहाँ दिखेगा।")} /><VisitList rows={r.data} as="tenant" /></>);
}
