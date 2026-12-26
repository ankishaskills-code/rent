"use client";
import { useState } from "react";

/**
 * Opens a chat with this number and the message typed in.
 * Main button — phone/tablet (also with "Desktop site" on): api.whatsapp.com in the same tab, which
 * Android and iPhone hand to the WhatsApp app. Computer: WhatsApp Web's send page in a new tab.
 * "App" / "Web" are plain links for when the main choice doesn't suit this device; "Copy text" for
 * numbers that are not on WhatsApp.
 */
function isPhone() {
  if (/Android|iPhone|iPad|iPod|Mobile/i.test(navigator.userAgent)) return true;
  // Chrome's "Desktop site" hides the phone in the user agent, but the screen is still touch.
  return navigator.maxTouchPoints > 0 && Math.min(screen.width, screen.height) < 900;
}

export function WaButton({ phone, text, className, label = "WhatsApp" }: { phone: string; text: string; className?: string; label?: string }) {
  const [copied, setCopied] = useState(false);
  const q = `phone=${phone}&text=${encodeURIComponent(text)}`;
  const app = `https://api.whatsapp.com/send?${q}`;
  const web = `https://web.whatsapp.com/send?${q}`;
  const small = "text-xs font-semibold text-ink-500 underline hover:text-brand-700";
  return (
    <span className="inline-flex flex-wrap items-center gap-2">
      <a href={app} target="_blank" rel="noopener noreferrer" className={className}
        onClick={(e) => {
          e.preventDefault();
          if (isPhone()) window.location.href = app;
          else window.open(web, "_blank", "noopener,noreferrer");
        }}>{label}</a>
      <a href={app} target="_blank" rel="noopener noreferrer" className={small} title="Open in the WhatsApp app (phone or WhatsApp Desktop)">App</a>
      <a href={web} target="_blank" rel="noopener noreferrer" className={small} title="Open in WhatsApp Web (computer)">Web</a>
      <button type="button" className={small} title="Copy the message, e.g. if this number is not on WhatsApp"
        onClick={async () => { try { await navigator.clipboard.writeText(text); setCopied(true); setTimeout(() => setCopied(false), 2000); } catch { /* clipboard blocked */ } }}>
        {copied ? "Copied ✓" : "Copy text"}
      </button>
    </span>
  );
}
