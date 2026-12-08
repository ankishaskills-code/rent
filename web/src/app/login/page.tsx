import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { apiGetOrNull, getMe } from "@/lib/api";
import { LoginForm, type AuthConfig } from "@/components/LoginForm";

export const metadata: Metadata = { title: "Log in", robots: { index: false } };

export default async function LoginPage({ searchParams }: { searchParams: Promise<{ next?: string }> }) {
  const { next } = await searchParams;
  if (await getMe()) redirect(next && next.startsWith("/") && !next.startsWith("//") ? next : "/dashboard");
  const config = await apiGetOrNull<{ data: { auth?: AuthConfig } }>("config", { revalidate: 60 });
  return <div className="container-page py-12"><LoginForm next={next ?? null} auth={config?.data.auth ?? null} /></div>;
}
