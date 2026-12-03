import { requireStaff } from "@/lib/admin";
import { apiGet } from "@/lib/api";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

type Role = { id: number; name: string; users: number; protected: boolean; permissions: string[] };

export default async function AdminRoles() {
  await requireStaff("roles.manage");
  const r = await apiGet<{ data: Role[]; meta: { all_permissions: string[] } }>("admin/roles", { auth: true });
  const opts = r.meta.all_permissions.map((p) => [p, p] as [string, string]);
  return (
    <>
      <PageHeader title="Roles & permissions" sub="Assign roles to people from their user page. Built-in roles are protected." />
      <div className="space-y-4">
        {r.data.map((role) => (
          <section key={role.id} className="card p-5">
            <h2 className="font-bold">{role.name} <span className="text-sm font-normal text-ink-500">· {role.users} user(s){role.protected ? " · protected" : ""}</span></h2>
            {role.protected || role.name === "admin" ? (
              <p className="mt-2 text-sm text-ink-700">{role.name === "super_admin" ? "All permissions." : role.permissions.length ? role.permissions.join(", ") : "Marketplace role — access is controlled by ownership, not permissions."}</p>
            ) : (
              <div className="mt-3"><QuickForm path={`admin/roles/${role.id}`} method="PUT" reset={false} fields={[{ name: "permissions", label: "Permissions", type: "multiselect", defaultValue: role.permissions, options: opts }]} /></div>
            )}
          </section>
        ))}
      </div>
      <section className="card mt-6 p-5"><h2 className="mb-3 font-bold">Create a staff role</h2>
        <QuickForm path="admin/roles" done="Role created." fields={[{ name: "name", label: "Role name", required: true, placeholder: "moderator" }, { name: "permissions", label: "Permissions", type: "multiselect", options: opts }]} />
      </section>
    </>
  );
}
