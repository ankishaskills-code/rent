"use client";
import { createContext, useContext } from "react";
import type { Named } from "@/lib/tx-shared";

const LocaleContext = createContext<"en" | "hi">("en");

/** Gives client components the visitor's language (set once in the root layout). */
export function LocaleProvider({ locale, children }: { locale: "en" | "hi"; children: React.ReactNode }) {
  return <LocaleContext.Provider value={locale}>{children}</LocaleContext.Provider>;
}

/** Client-side version of getTx(): `t("Rent", "किराया")`, `name(item)`. */
export function useTx() {
  const hi = useContext(LocaleContext) === "hi";
  return {
    hi,
    t: (en: string, h: string) => (hi ? h : en),
    name: (o: Named | null | undefined) => (o ? (hi && o.name_hi ? o.name_hi : o.name) : ""),
  };
}
