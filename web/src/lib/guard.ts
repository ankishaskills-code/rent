import "server-only";
import { redirect } from "next/navigation";
import { getMe } from "./api";
import type { Me } from "./types";

export async function requireUser(next: string): Promise<Me> {
  const me = await getMe();
  if (!me) redirect(`/login?next=${encodeURIComponent(next)}`);
  return me;
}

export const isOwnerRole = (me: Me) => me.roles.some((r) => ["owner", "pg_owner", "agent"].includes(r));
export const isStaff = (me: Me) => !!me.permissions?.includes("dashboard.view");
