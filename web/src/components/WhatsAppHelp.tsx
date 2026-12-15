"use client";
import { usePathname } from "next/navigation";
import { Icon } from "./Icon";
import { useTx } from "./LocaleProvider";

/** Floating "Help on WhatsApp" button on public pages. Hidden in the admin panel and the in-app login page. */
export function WhatsAppHelp({ href }: { href: string }) {
  const { t } = useTx();
  const path = usePathname() ?? "";
  if (path.startsWith("/admin") || path.startsWith("/app-login") || path.startsWith("/contact")) return null;
  return (
    <a href={href} target="_blank" rel="noopener noreferrer" aria-label={t("Need help? Chat with us on WhatsApp", "मदद चाहिए? व्हाट्सऐप पर बात करें")}
      className="fixed bottom-24 right-4 z-40 inline-flex items-center gap-2 rounded-full bg-[#25D366] px-4 py-3 text-sm font-semibold text-white shadow-lg hover:bg-[#1ebe5b] sm:bottom-6">
      <Icon name="whatsapp" className="h-5 w-5" /> <span className="hidden sm:inline">{t("Need help?", "मदद चाहिए?")}</span>
    </a>
  );
}
