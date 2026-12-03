import "server-only";
import { notFound } from "next/navigation";
import { requireUser } from "./guard";

export async function requireStaff(perm?: string) {
  const me = await requireUser("/admin");
  const perms = me.permissions ?? [];
  if (!perms.includes("dashboard.view") || (perm && !perms.includes(perm) && !me.roles.includes("super_admin"))) notFound();
  return { me, can: (p: string) => me.roles.includes("super_admin") || perms.includes(p) };
}
