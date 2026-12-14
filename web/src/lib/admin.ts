import "server-only";
import { notFound, redirect } from "next/navigation";
import { requireUser } from "./guard";

export async function requireStaff(perm?: string) {
  const me = await requireUser("/admin");
  const perms = me.permissions ?? [];
  const superAdmin = me.roles.includes("super_admin");
  // Logged in, but not with an admin account: explain and offer to switch, instead of a bare 404.
  if (!superAdmin && !perms.includes("dashboard.view")) redirect("/admin-access");
  if (perm && !superAdmin && !perms.includes(perm)) notFound();
  return { me, can: (p: string) => me.roles.includes("super_admin") || perms.includes(p) };
}
