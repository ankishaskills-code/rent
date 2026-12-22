"use client";
import { useEffect } from "react";

type F = Record<string, string | string[] | undefined>;

/**
 * Tells the admin analytics what people search for: the filters and how many results came back.
 * Sent once per distinct search per browser session, with the same random id as the visitor
 * counter. No name, phone or IP is stored.
 */
export function SearchBeacon({ filters, results }: { filters: F; results: number }) {
  const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v) || undefined;
  const body = {
    city: one(filters.city), locality: one(filters.locality), category: one(filters.category),
    purpose: one(filters.purpose), max_rent: one(filters.max_rent) ? Number(one(filters.max_rent)) : undefined, q: one(filters.q),
  };
  const key = JSON.stringify(body) + results;
  useEffect(() => {
    try {
      const seen = JSON.parse(sessionStorage.getItem("rm_searches") ?? "[]") as string[];
      if (seen.includes(key)) return;
      let id = localStorage.getItem("rm_vid");
      if (!id || !/^[a-z0-9]{32}$/.test(id)) {
        id = Array.from(crypto.getRandomValues(new Uint8Array(16)), (b) => b.toString(16).padStart(2, "0")).join("");
        localStorage.setItem("rm_vid", id);
      }
      sessionStorage.setItem("rm_searches", JSON.stringify([...seen.slice(-49), key]));
      fetch("/api/proxy/v1/track/search", {
        method: "POST", credentials: "same-origin", keepalive: true,
        headers: { Accept: "application/json", "Content-Type": "application/json", "X-RM-CSRF": "1" },
        body: JSON.stringify({ source: "web", id, results, ...body }),
      }).catch(() => {});
    } catch { /* storage blocked: skip */ }
  }, [key]); // eslint-disable-line react-hooks/exhaustive-deps
  return null;
}
