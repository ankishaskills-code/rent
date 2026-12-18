import "server-only";
import { headers } from "next/headers";
import { redirect } from "next/navigation";
import { API_BASE_URL } from "./config";
import { getToken } from "./session";
import type { Me } from "./types";

export class ApiError extends Error {
  constructor(public status: number, message: string, public body?: unknown) {
    super(message);
  }
}

type Opts = { revalidate?: number | false; auth?: boolean; searchParams?: Record<string, string | string[] | undefined> };

function buildUrl(path: string, params?: Opts["searchParams"]) {
  const url = new URL(`${API_BASE_URL}/api/v1/${path.replace(/^\//, "")}`);
  for (const [k, v] of Object.entries(params ?? {})) {
    if (v === undefined || v === "") continue;
    if (Array.isArray(v)) v.filter(Boolean).forEach((x) => url.searchParams.append(`${k}[]`, x));
    else url.searchParams.set(k, v);
  }
  return url.toString();
}

/** Server-side GET against the Laravel API. Public data is cached briefly; authenticated data never. */
/** Forward the visitor's IP (from our own proxy) and user agent so per-visitor limits and view counts work. */
async function visitorHeaders(): Promise<Record<string, string>> {
  try {
    const h = await headers();
    const hops = h.get("x-forwarded-for")?.split(",").map((x) => x.trim()).filter(Boolean);
    const ip = h.get("x-real-ip") ?? hops?.[hops.length - 1];
    const ua = h.get("user-agent");
    return { ...(ip ? { "X-Forwarded-For": ip } : {}), ...(ua ? { "User-Agent": ua.slice(0, 255) } : {}) };
  } catch {
    return {}; // outside a request (build time)
  }
}

export async function apiGet<T>(path: string, opts: Opts = {}): Promise<T> {
  const token = opts.auth ? await getToken() : undefined;
  // Layouts and pages render in parallel: a signed-out request to a private page must not hit the API at all.
  if (opts.auth && !token) redirect("/login");
  const personal = !!token || opts.revalidate === false;
  const res = await fetch(buildUrl(path, opts.searchParams), {
    headers: { Accept: "application/json", ...(token ? { Authorization: `Bearer ${token}` } : {}), ...(personal ? await visitorHeaders() : {}) },
    ...(personal ? { cache: "no-store" as const } : { next: { revalidate: opts.revalidate ?? 60 } }),
  });
  if (!res.ok) {
    let body: unknown;
    try { body = await res.json(); } catch { /* not json */ }
    throw new ApiError(res.status, `API ${res.status} for ${path}`, body);
  }
  return res.json() as Promise<T>;
}

/** Like apiGet but returns null on 404 (for pages that should render notFound()). */
export async function apiGetOrNull<T>(path: string, opts: Opts = {}): Promise<T | null> {
  try {
    return await apiGet<T>(path, opts);
  } catch (e) {
    if (e instanceof ApiError && e.status === 404) return null;
    throw e;
  }
}

/** Current user, or null when signed out / token expired. */
export async function getMe(): Promise<Me | null> {
  if (!(await getToken())) return null;
  try {
    return (await apiGet<{ data: Me }>("me", { auth: true })).data;
  } catch (e) {
    if (e instanceof ApiError && (e.status === 401 || e.status === 403)) return null;
    throw e;
  }
}

/** Server-side POST that never throws or waits long: used for anonymous counters (e.g. APK downloads). */
export async function apiPostQuiet(path: string, body: unknown): Promise<void> {
  try {
    await fetch(buildUrl(path), {
      method: "POST",
      headers: { Accept: "application/json", "Content-Type": "application/json", ...(await visitorHeaders()) },
      body: JSON.stringify(body), cache: "no-store", signal: AbortSignal.timeout(2000),
    });
  } catch { /* counting must never break the page */ }
}
