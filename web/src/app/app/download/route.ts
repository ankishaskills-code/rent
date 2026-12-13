import { createReadStream } from "node:fs";
import { Readable } from "node:stream";
import { appFilePath, getAppInfo } from "@/lib/app-download";

export const dynamic = "force-dynamic";

/** Streams the published Android app. The file lives on the server, outside the website build. */
export async function GET() {
  const info = await getAppInfo();
  if (!info) {
    return new Response("The Android app is not available yet.", { status: 404, headers: { "Content-Type": "text/plain; charset=utf-8" } });
  }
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
