import { notFound, redirect } from "next/navigation";
import { apiGetOrNull } from "@/lib/api";

/** Short link /property/{id} → canonical SEO URL (used by map pins). */
export default async function ShortLink({ params }: { params: Promise<{ id: string }> }) {
  const { id } = await params;
  if (!/^[0-9a-z]{26}$/i.test(id)) notFound();
  const r = await apiGetOrNull<{ data: { url_path: string } }>(`properties/${id}`);
  if (!r) notFound();
  redirect(r.data.url_path);
}
