import { requireStaff } from "@/lib/admin";
import { getCities } from "@/lib/catalog";
import { PageHeader } from "@/components/dash/Shell";
import { QuickForm } from "@/components/admin/QuickForm";

export default async function AdminBroadcast() {
  await requireStaff("notifications.send");
  const cities = await getCities();
  return (
    <>
      <PageHeader title="Announcements" sub="Sent as in-app notifications. Use sparingly — every send is logged." />
      <section className="card p-5"><QuickForm path="admin/broadcasts" submit="Send announcement" done="Queued for delivery." fields={[
        { name: "title", label: "Title (≤ 80)", required: true }, { name: "body", label: "Message (≤ 300)", type: "textarea", required: true },
        { name: "audience", label: "Audience", type: "select", defaultValue: "all", options: [["all", "Everyone"], ["tenants", "Tenants"], ["owners", "Owners, PG owners & agents"]] },
        { name: "city_id", label: "City", type: "select", defaultValue: "", options: [["", "All cities"], ...cities.map((c) => [String(c.id), c.name] as [string, string])] },
        { name: "link", label: "Link (optional, e.g. /owner/plans)" },
      ]} /></section>
    </>
  );
}
