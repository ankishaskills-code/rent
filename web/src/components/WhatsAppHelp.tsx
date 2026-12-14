"use client";
import { usePathname } from "next/navigation";
import { Icon } from "./Icon";

/** Floating "Help on WhatsApp" button on public pages. Hidden in the admin panel and the in-app login page. */
export function WhatsAppHelp({ href }: { href: string }) {
  const path = usePathname() ?? "";
  if (path.startsWith("/admin") || path.startsWith("/app-login") || path.startsWith("/contact")) return null;
  return (
    <a href={href} target="_blank" rel="noopener noreferrer" aria-label="Need help? Chat with us on WhatsApp"
      className="fixed bottom-24 right-4 z-40 inline-flex items-center gap-2 rounded-full bg-[#25D366] px-4 py-3 text-sm font-semibold text-white shadow-lg hover:bg-[#1ebe5b] sm:bottom-6">
      <Icon name="whatsapp" className="h-5 w-5" /> <span className="hidden sm:inline">Need help?</span>
    </a>
  );
}
