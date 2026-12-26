"use client";
import { useState } from "react";

/**
 * Opens a chat with this number and the message typed in.
 * Phone/tablet: the WhatsApp app directly (whatsapp://). Computer: WhatsApp Web.
 * wa.me alone often stops on a "Continue to chat" page or loses the number in some browsers.
 */
export function WaButton({ phone, text, className, label = "WhatsApp" }: { phone: string; text: string; className?: string; label?: string }) {
  const [copied, setCopied] = useState(false);
  const q = `phone=${phone}&text=${encodeURIComponent(text)}`;
  const fallback = `https://api.whatsapp.com/send?${q}`;
  return (
    <span className="inline-flex flex-wrap items-center gap-2">
      <a href={fallback} target="_blank" rel="noopener noreferrer" className={className}
        onClick={(e) => {
          e.preventDefault();
          if (/Android|iPhone|iPad|iPod/i.test(navigator.userAgent)) window.location.href = `whatsapp://send?${q}`;
          else window.open(`https://web.whatsapp.com/send?${q}`, "_blank", "noopener,noreferrer");
        }}>{label}</a>
      <button type="button" className="text-xs font-semibold text-ink-500 underline hover:text-brand-700" title="Copy the message, e.g. if this number is not on WhatsApp"
        onClick={async () => { try { await navigator.clipboard.writeText(text); setCopied(true); setTimeout(() => setCopied(false), 2000); } catch { /* clipboard blocked */ } }}>
        {copied ? "Copied ✓" : "Copy text"}
      </button>
    </span>
  );
}
