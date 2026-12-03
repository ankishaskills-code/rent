import "server-only";
import { cookies } from "next/headers";
import { TOKEN_COOKIE } from "./config";

/** The API token lives only in an HttpOnly cookie; browser JavaScript never sees it. */
export async function getToken(): Promise<string | undefined> {
  return (await cookies()).get(TOKEN_COOKIE)?.value;
}
