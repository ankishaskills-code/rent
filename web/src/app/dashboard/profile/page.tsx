import { apiGet } from "@/lib/api";
import { requireUser } from "@/lib/guard";
import { PageHeader } from "@/components/dash/Shell";
import { ProfileForms } from "@/components/dash/ProfileForms";

type Session = { id: number; device_name: string; last_used_at: string | null; created_at: string; is_current: boolean };
type Blocked = { user_id: number; display_name: string | null; blocked_at: string };

export default async function ProfilePage() {
  const me = await requireUser("/dashboard/profile");
  const [sessions, blocks] = await Promise.all([
    apiGet<{ data: Session[] }>("auth/sessions", { auth: true }),
    apiGet<{ data: Blocked[] }>("blocks", { auth: true }),
  ]);
  return (<><PageHeader title="Profile & settings" /><ProfileForms me={me} sessions={sessions.data} blocks={blocks.data} /></>);
}
