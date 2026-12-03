import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { SettingsForm } from "@/components/admin/SettingsForm";

export default async function AdminSettings() {
  await requireStaff("settings.manage");
  const r = await apiGet<{ data: Record<string, { key: string; value: unknown; is_public: boolean }[]> }>("admin/settings", { auth: true });
  return (<><PageHeader title="Website & app settings" /><SettingsForm groups={r.data} /></>);
}
