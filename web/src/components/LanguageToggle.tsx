"use client";
import { useRouter } from "next/navigation";

export function LanguageToggle({ locale }: { locale: "en" | "hi" }) {
  const router = useRouter();
  const next = locale === "en" ? "hi" : "en";
  return (
    <button
      type="button"
      className="btn-ghost px-2 py-1.5 text-xs"
      aria-label={next === "hi" ? "हिन्दी में देखें" : "View in English"}
      onClick={() => {
        document.cookie = `rm_lang=${next}; path=/; max-age=31536000; samesite=lax`;
        router.refresh();
      }}
    >
      {next === "hi" ? "हिन्दी" : "English"}
    </button>
  );
}
