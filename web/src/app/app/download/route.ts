import { createReadStream } from "node:fs";
import { Readable } from "node:stream";
import { createHash } from "node:crypto";
import { headers } from "next/headers";
import { appFilePath, getAppInfo } from "@/lib/app-download";
import { apiPostQuiet } from "@/lib/api";

export const dynamic = "force-dynamic";

/** Streams the published Android app. The file lives on the server, outside the website build. */
export async function GET() {
  const info = await getAppInfo();
  if (!info) {
    return new Response("The Android app is not available yet.", { status: 404, headers: { "Content-Type": "text/plain; charset=utf-8" } });
  }
  // Count the download (once a day per network + phone model); no IP is stored, only a hash.
  const h = await headers();
  const who = `${h.get("x-real-ip") ?? h.get("x-forwarded-for") ?? ""}|${h.get("user-agent") ?? ""}`;
  void apiPostQuiet("track", { channel: "download", id: createHash("sha256").update(who).digest("hex").slice(0, 32) });

  const stream = Readable.toWeb(createReadStream(appFilePath(info))) as ReadableStream;
  return new Response(stream, {
    headers: {
      "Content-Type": "application/vnd.android.package-archive",
      "Content-Length": String(info.size),
      "Content-Disposition": `attachment; filename="${info.file}"`,
      "Cache-Control": "no-cache",
      "X-Content-Type-Options": "nosniff",
    },
  });
}
