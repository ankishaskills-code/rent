import { getAppInfo, sizeLabel } from "@/lib/app-download";

export const dynamic = "force-dynamic";

/** The latest Android app version. The app asks this when it opens and offers the update. */
export async function GET() {
  const info = await getAppInfo();
  if (!info) return Response.json({ version: null }, { status: 404, headers: { "Cache-Control": "no-cache" } });
  return Response.json(
    { version: info.version, min_supported: info.minSupported || null, size: sizeLabel(info.size), download_path: "/app/download" },
    { headers: { "Cache-Control": "public, max-age=300" } },
  );
}
