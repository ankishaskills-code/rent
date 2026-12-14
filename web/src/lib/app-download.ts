import "server-only";
import { readFile, stat } from "node:fs/promises";
import path from "node:path";

/**
 * The Android app (APK) is not part of the website build. deploy/publish-app.sh puts it in this folder
 * on the server, next to an app.json that describes it. When nothing has been published yet, every
 * download link on the site stays hidden.
 */
export const APP_DOWNLOAD_DIR = process.env.APP_DOWNLOAD_DIR || "/var/www/rentmyghar/downloads";

export type AppInfo = {
  version: string;
  file: string;
  /** Bytes */
  size: number;
  sha256: string;
  updated: string;
  minAndroid: string;
  /** Older app versions must update before they can be used (empty = none). */
  minSupported: string;
};

const VERSION = /^\d+\.\d+\.\d+$/;
const FILE = /^RentMyGhar-\d+\.\d+\.\d+\.apk$/;

export async function getAppInfo(): Promise<AppInfo | null> {
  try {
    const raw = JSON.parse(await readFile(path.join(APP_DOWNLOAD_DIR, "app.json"), "utf8"));
    const version = String(raw.version ?? "");
    const file = String(raw.file ?? "");
    if (!VERSION.test(version) || !FILE.test(file)) return null;
    const st = await stat(path.join(APP_DOWNLOAD_DIR, file));
    if (!st.isFile() || st.size < 1_000_000) return null;
    return {
      version,
      file,
      size: st.size,
      sha256: /^[0-9a-f]{64}$/.test(String(raw.sha256)) ? String(raw.sha256) : "",
      updated: String(raw.updated ?? ""),
      minAndroid: String(raw.min_android ?? "7.0"),
      minSupported: VERSION.test(String(raw.min_supported ?? "")) ? String(raw.min_supported) : "",
    };
  } catch {
    return null;
  }
}

export function appFilePath(info: AppInfo): string {
  return path.join(APP_DOWNLOAD_DIR, info.file);
}

export function sizeLabel(bytes: number): string {
  return `${Math.round(bytes / 1_000_000)} MB`;
}
