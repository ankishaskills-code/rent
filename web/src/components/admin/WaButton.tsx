"use client";
import { useState } from "react";

/**
 * Opens a chat with this number and the message typed in.
 * Phone/tablet (also with "Desktop site" switched on): the WhatsApp app directly (whatsapp://).
 * Computer: api.whatsapp.com, which keeps the number and text and offers "Continue to chat" →
 * WhatsApp Desktop or "use WhatsApp Web". Opening web.whatsapp.com directly drops them when
 * WhatsApp Web is already open in another tab or needs a fresh login.
 */
function isPhone() {
  if (/Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent)) return true;
  // Chrome's "Desktop site" hides the phone in the user agent, but the screen is still touch.
  return navigator.maxTouchPoints > 0 && Math.min(screen.width, screen.height) < 900;
}

export function WaButton({ phone, text, className, label = "WhatsApp" }: { phone: string; text: string; className?: string; label?: string }) {
  const [copied, setCopied] = useState(false);
  const q = `phone=${phone}&text=${encodeURIComponent(text)}`;
  const fallback = `https://api.whatsapp.com/send?${q}`;
  return (
    <span className="inline-flex flex-wrap items-center gap-2">
      <a href={fallback} target="_blank" rel="noopener noreferrer" className={className}
        onClick={(e) => {
          e.preventDefault();
          if (isPhone()) window.location.href = `whatsapp://send?${q}`;
          else window.open(fallback, "_blank", "noopener,noreferrer");
        }}>{label}</a>
      <button type="button" className="text-xs font-semibold text-ink-500 underline hover:text-brand-700" title="Copy the message, e.g. if this number is not on WhatsApp"
        onClick={async () => { try { await navigator.clipboard.writeText(text); setCopied(true); setTimeout(() => setCopied(false), 2000); } catch { /* clipboard blocked */ } }}>
        {copied ? "Copied ✓" : "Copy text"}
      </button>
    </span>
  );
}
