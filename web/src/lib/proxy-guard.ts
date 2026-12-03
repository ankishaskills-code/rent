import { NextRequest } from "next/server";

/**
 * CSRF defence for cookie-authenticated mutations: require our custom header (which cross-site
 * forms can't send) and, when present, a same-origin Origin header.
 */
export function isSafeMutation(req: NextRequest): boolean {
  if (req.headers.get("x-rm-csrf") !== "1") return false;
  const origin = req.headers.get("origin");
  if (!origin) return true;
  try {
    return new URL(origin).host === req.headers.get("host");
  } catch {
    return false;
  }
}

/**
 * Real client IP for rate limiting in Laravel. Prefer X-Real-IP set by our own Nginx; otherwise the
 * LAST X-Forwarded-For hop (added by our proxy). The first hop is client-controlled and can be spoofed.
 */
export function clientIp(req: NextRequest): string | undefined {
  const real = req.headers.get("x-real-ip")?.trim();
  if (real) return real;
  const hops = req.headers.get("x-forwarded-for")?.split(",").map((h) => h.trim()).filter(Boolean);
  return hops?.length ? hops[hops.length - 1] : undefined;
}
