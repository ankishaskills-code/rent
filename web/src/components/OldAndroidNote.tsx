"use client";

import Link from "next/link";
import { useEffect, useState } from "react";

/** On phones older than Android 7 the app can't be installed: say so and point to the website instead. */
export function OldAndroidNote({ text, cta }: { text: string; cta: string }) {
  const [version, setVersion] = useState<number | null>(null);
  useEffect(() => {
    const m = navigator.userAgent.match(/Android (\d+)/i);
    if (m && Number(m[1]) < 7) setVersion(Number(m[1]));
  }, []);
  if (version === null) return null;
  return (
    <div role="status" className="mt-6 max-w-xl rounded-lg bg-white p-4 text-sm text-ink-900">
      <p>{text.replace("{v}", String(version))}</p>
      <Link href="/" className="btn-primary mt-3 inline-flex px-4 py-2">{cta}</Link>
    </div>
  );
}
