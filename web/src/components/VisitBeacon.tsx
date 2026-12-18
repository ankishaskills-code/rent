"use client";
import { usePathname } from "next/navigation";
import { useEffect } from "react";

/**
 * Anonymous visitor counter for the admin dashboard: once a day each browser sends a random id
 * (kept in this browser only). No name, phone or IP is stored. Admin pages are not counted.
 */
export function VisitBeacon() {
  const path = usePathname();
  useEffect(() => {
    if (path.startsWith("/admin")) return;
    try {
      const today = new Date().toISOString().slice(0, 10);
      if (localStorage.getItem("rm_vday") === today) return;
      let id = localStorage.getItem("rm_vid");
      if (!id || !/^[a-z0-9]{32}$/.test(id)) {
        id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, "0")).join("");
        localStorage.setItem("rm_vid", id);
      }
      localStorage.setItem("rm_vday", today);
      fetch("/api/proxy/v1/track", {
        method: "POST", credentials: "same-origin", keepalive: true,
        headers: { Accept: "application/json", "Content-Type": "application/json", "X-RM-CSRF": "1" },
        body: JSON.stringify({ channel: "web", id }),
      }).catch(() => localStorage.removeItem("rm_vday"));
    } catch { /* storage blocked (private mode): don't count */ }
  }, [path]);
  return null;
}
