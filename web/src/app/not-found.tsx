import Link from "next/link";
import { getTx } from "@/lib/tx";

export default async function NotFound() {
  const { t } = await getTx();
  return (
    <div className="container-page grid place-items-center py-24 text-center">
      <p className="text-5xl font-extrabold text-brand-600">404</p>
      <h1 className="mt-2 text-2xl font-bold">{t("This page isn't available", "यह पेज उपलब्ध नहीं है")}</h1>
      <p className="mt-2 max-w-md text-ink-500">{t("The listing may have been rented out or removed, or the link is wrong.", "हो सकता है प्रॉपर्टी किराये पर चली गई हो या हटा दी गई हो, या लिंक ग़लत हो।")}</p>
      <Link href="/" className="btn-primary mt-6">{t("Back to home", "होम पेज पर जाएँ")}</Link>
    </div>
  );
}
