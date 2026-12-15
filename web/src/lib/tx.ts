import "server-only";
import { getLocale } from "./i18n";

import type { Named } from "./tx-shared";
export type { Named };

/**
 * Server-side translation helper: `t("Rent", "किराया")` returns the right one for the visitor's language,
 * and `name(x)` picks an item's Hindi name when Hindi is on and one exists.
 */
export async function getTx() {
  const hi = (await getLocale()) === "hi";
  return {
    hi,
    t: (en: string, h: string) => (hi ? h : en),
    name: (o: Named | null | undefined) => (o ? (hi && o.name_hi ? o.name_hi : o.name) : ""),
  };
}
