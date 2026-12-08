"use client";
import { useRouter } from "next/navigation";
import { CompleteProfile } from "@/components/ContactUnlock";

export function CompleteProfileBox({ missing }: { missing: string[] }) {
  const router = useRouter();
  return <div className="card mb-8 max-w-lg p-5"><CompleteProfile missing={missing} onDone={() => router.refresh()} /></div>;
}
