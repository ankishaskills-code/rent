import "server-only";
import { cookies } from "next/headers";
import en, { type Messages } from "@/messages/en";
import hi from "@/messages/hi";

export type Locale = "en" | "hi";
export const LOCALE_COOKIE = "rm_lang";

export async function getLocale(): Promise<Locale> {
  return (await cookies()).get(LOCALE_COOKIE)?.value === "hi" ? "hi" : "en";
}

export async function getMessages(): Promise<{ locale: Locale; t: Messages }> {
  const locale = await getLocale();
  return { locale, t: locale === "hi" ? hi : en };
}
