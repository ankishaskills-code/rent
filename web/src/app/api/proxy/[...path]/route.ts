import { NextRequest, NextResponse } from "next/server";
import { API_BASE_URL, TOKEN_COOKIE } from "@/lib/config";
import { clientIp, isSafeMutation } from "@/lib/proxy-guard";

/**
 * Same-origin proxy for browser calls: /api/proxy/v1/... → Laravel /api/v1/...
 * Adds the bearer token from the HttpOnly cookie. Token-issuing auth endpoints and webhooks are not reachable here
 * (they go through /api/auth/*); session management (auth/sessions, auth/logout-all) is.
 */
async function handle(req: NextRequest, ctx: { params: Promise<{ path: string[] }> }) {
  const { path } = await ctx.params;
  const joined = path.join("/");
  if (!joined.startsWith("v1/") || /^v1\/(auth\/(otp|login|password|logout$)|webhooks)/.test(joined) || joined.includes("..")) {
    return NextResponse.json({ message: "Not found" }, { status: 404 });
  }
  if (req.method !== "GET" && !isSafeMutation(req)) {
    return NextResponse.json({ message: "Blocked" }, { status: 403 });
  }

  const token = req.cookies.get(TOKEN_COOKIE)?.value;
  const ip = clientIp(req);
  const headers: Record<string, string> = { Accept: req.headers.get("accept") ?? "application/json" };
  const ct = req.headers.get("content-type");
  if (ct) headers["Content-Type"] = ct;
  if (token) headers.Authorization = `Bearer ${token}`;
  if (ip) headers["X-Forwarded-For"] = ip;

  const upstream = await fetch(`${API_BASE_URL}/api/${joined}${req.nextUrl.search}`, {
    method: req.method,
    headers,
    body: req.method === "GET" || req.method === "HEAD" ? undefined : await req.arrayBuffer(),
    cache: "no-store",
    redirect: "manual",
  });

  const out = new NextResponse(upstream.body, { status: upstream.status });
  for (const h of ["content-type", "content-disposition", "retry-after", "cache-control"]) {
    const v = upstream.headers.get(h);
    if (v) out.headers.set(h, v);
  }
  // Token rejected upstream → clear the stale cookie so the UI shows signed-out state.
  if (upstream.status === 401 && token) out.cookies.delete(TOKEN_COOKIE);
  return out;
}

export { handle as GET, handle as POST, handle as PUT, handle as PATCH, handle as DELETE };
