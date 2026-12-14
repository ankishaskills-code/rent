import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { getMe } from "@/lib/api";
import { SwitchAccountButton } from "@/components/SwitchAccountButton";

export const metadata: Metadata = { title: "Admin panel", robots: { index: false, follow: false } };

/** Shown when someone opens /admin while logged in with an account that isn't an admin. */
export default async function AdminAccessPage() {
  const me = await getMe();
  if (!me) redirect("/login?next=%2Fadmin");
  if (me.roles.includes("super_admin") || me.permissions?.includes("dashboard.view")) redirect("/admin");
  const last4 = me.phone.slice(-4);
  return (
    <div className="container-page py-12">
      <div className="card mx-auto max-w-md p-6 sm:p-8">
        <h1 className="text-2xl font-bold">This account isn&apos;t an admin</h1>
        <p className="mt-3 text-sm text-ink-700">
          You&apos;re logged in as <strong>{me.name ?? "a user"}</strong> (number ending {last4}). The admin panel only opens for admin accounts.
        </p>
        <p className="mt-2 text-sm text-ink-700">Log out, then log in with your admin mobile number.</p>
        <SwitchAccountButton />
      </div>
    </div>
  );
}
