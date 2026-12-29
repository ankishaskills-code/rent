import { requireStaff } from "@/lib/admin";
import { PageHeader } from "@/components/dash/Shell";
import { OutreachTool } from "@/components/admin/OutreachTool";

export default async function AdminOutreach() {
  await requireStaff("notifications.send");
  return (
    <>
      <PageHeader title="WhatsApp outreach" sub="Add numbers you collected, then message people one at a time from your WhatsApp. You check and send every message yourself." />
      <OutreachTool />
    </>
  );
}
