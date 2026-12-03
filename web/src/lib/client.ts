"use client";

/** Browser → Next.js proxy → Laravel. The proxy attaches the HttpOnly token; the custom header blocks CSRF. */
export class ClientApiError extends Error {
  constructor(public status: number, message: string, public errors?: Record<string, string[]>, public body?: any) {
    super(message);
  }
}

export async function api<T = any>(path: string, init: { method?: string; body?: unknown; form?: FormData } = {}): Promise<T> {
  const headers: Record<string, string> = { Accept: "application/json", "X-RM-CSRF": "1" };
  let body: BodyInit | undefined;
  if (init.form) body = init.form;
  else if (init.body !== undefined) {
    headers["Content-Type"] = "application/json";
    body = JSON.stringify(init.body);
  }
  const res = await fetch(`/api/proxy/v1/${path.replace(/^\//, "")}`, { method: init.method ?? (body ? "POST" : "GET"), headers, body, credentials: "same-origin" });
  const isJson = res.headers.get("content-type")?.includes("application/json");
  const data = isJson ? await res.json().catch(() => ({})) : undefined;
  if (!res.ok) {
    const firstError = data?.errors ? (Object.values(data.errors)[0] as string[])?.[0] : undefined;
    throw new ClientApiError(res.status, firstError ?? data?.message ?? "Something went wrong. Please try again.", data?.errors, data);
  }
  return data as T;
}
