import { NextRequest, NextResponse } from "next/server";
import { API_BASE_URL, TOKEN_COOKIE } from "@/lib/config";
import { clientIp, isSafeMutation } from "@/lib/proxy-guard";

const ACTIONS: Record<string, string> = {
  "otp-send": "auth/otp/send",
  "otp-verify": "auth/otp/verify",
  firebase: "auth/firebase",
  login: "auth/login",
  "password-reset": "auth/password/reset",
  logout: "auth/logout",
};

/** Auth endpoints: forward to Laravel and keep the issued token in an HttpOnly cookie. */
export async function POST(req: NextRequest, ctx: { params: Promise<{ action: string }> }) {
  const { action } = await ctx.params;
  const target = ACTIONS[action];
  if (!target) return NextResponse.json({ message: "Not found" }, { status: 404 });
  if (!isSafeMutation(req)) return NextResponse.json({ message: "Blocked" }, { status: 403 });

  const token = req.cookies.get(TOKEN_COOKIE)?.value;
  const body = action === "logout" ? "{}" : await req.text();
  const ip = clientIp(req);

  const upstream = await fetch(`${API_BASE_URL}/api/v1/${target}`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      "Content-Type": "application/json",
      ...(ip ? { "X-Forwarded-For": ip } : {}),
      ...(token && action === "logout" ? { Authorization: `Bearer ${token}` } : {}),
    },
    body,
    cache: "no-store",
  });
  const data = await upstream.json().catch(() => ({}));

  if (action === "logout") {
    const res = NextResponse.json({ message: "Logged out." });
    res.cookies.delete(TOKEN_COOKIE);
    return res;
  }

  if (upstream.ok && typeof data.token === "string") {
    const { token: issued, ...rest } = data; // never hand the token to browser JS
    const res = NextResponse.json(rest, { status: upstream.status });
    res.cookies.set(TOKEN_COOKIE, issued, {
      httpOnly: true,
      secure: process.env.NODE_ENV === "production",
      sameSite: "lax",
      path: "/",
      maxAge: 60 * 60 * 24 * 60,
    });
    return res;
  }

  return NextResponse.json(data, { status: upstream.status, headers: retryHeader(upstream) });
}

function retryHeader(r: Response): Record<string, string> {
  const v = r.headers.get("retry-after");
  return v ? { "Retry-After": v } : {};
}
