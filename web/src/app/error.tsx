"use client";
import { useTx } from "@/components/LocaleProvider";

export default function Error({ reset }: { error: Error; reset: () => void }) {
  const { t } = useTx();
  return (
    <div className="container-page grid place-items-center py-24 text-center">
      <h1 className="text-2xl font-bold">{t("Something went wrong", "कुछ ग़लत हो गया")}</h1>
      <p className="mt-2 text-ink-500">{t("Please try again. If it keeps happening, we're probably already on it.", "कृपया दोबारा कोशिश करें। अगर बार-बार ऐसा हो, तो हम शायद पहले से इसे ठीक कर रहे हैं।")}</p>
      <button onClick={reset} className="btn-primary mt-6">{t("Try again", "दोबारा कोशिश करें")}</button>
    </div>
  );
}
