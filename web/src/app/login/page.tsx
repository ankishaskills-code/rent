import type { Metadata } from "next";
import { redirect } from "next/navigation";
import { getMe } from "@/lib/api";
import { LoginForm } from "@/components/LoginForm";

export const metadata: Metadata = { title: "Log in", robots: { index: false } };

export default async function LoginPage({ searchParams }: { searchParams: Promise<{ next?: string }> }) {
  const { next } = await searchParams;
  if (await getMe()) redirect(next && next.startsWith("/") && !next.startsWith("//") ? next : "/dashboard");
  return <div className="container-page py-12"><LoginForm next={next ?? null} /></div>;
}
