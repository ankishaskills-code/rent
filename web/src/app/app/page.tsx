import type { Metadata } from "next";
import QRCode from "qrcode";
import { BRAND, SITE_URL } from "@/lib/config";
import { getMessages } from "@/lib/i18n";
import { getAppInfo, sizeLabel } from "@/lib/app-download";
import { Icon } from "@/components/Icon";
import { LogoMark } from "@/components/Logo";
import { OldAndroidNote } from "@/components/OldAndroidNote";

export const dynamic = "force-dynamic";

export const metadata: Metadata = {
  title: "Download the Android app",
  description: `Download the official ${BRAND} Android app: rooms, flats, PGs and roommates in Lakhimpur Kheri.`,
  alternates: { canonical: "/app" },
};

export default async function AppPage() {
  const [{ t }, info] = await Promise.all([getMessages(), getAppInfo()]);
  const a = t.app;
  const downloadUrl = `${SITE_URL.replace(/\/$/, "")}/app/download`;
  const qr = info
    ? await QRCode.toString(downloadUrl, { type: "svg", margin: 1, errorCorrectionLevel: "M", color: { dark: "#134e4a", light: "#ffffff" } })
    : "";

  return (
    <>
      <section className="bg-brand-900 text-white">
        <div className="container-page grid items-center gap-10 py-12 md:grid-cols-[1fr_auto] md:py-16">
          <div>
            <div className="flex items-center gap-3">
              <LogoMark className="h-14 w-14 rounded-2xl shadow-lg" />
              <span className="rounded-full bg-white/10 px-3 py-1 text-xs font-semibold">Android</span>
            </div>
            <h1 className="mt-5 text-3xl font-extrabold leading-tight sm:text-4xl">{a.pageTitle}</h1>
            <p className="mt-3 max-w-xl text-brand-100">{a.pageSub}</p>
            {info ? (
              <>
                <a href="/app/download" className="btn-accent mt-6 inline-flex px-6 py-3 text-base" download>
                  <Icon name="download" className="h-5 w-5" /> {a.cta}
                </a>
                <p className="mt-3 text-sm text-brand-100">
                  {a.version} {info.version} · {sizeLabel(info.size)} · {a.needs} {info.minAndroid} {a.orNewer} · {a.free}
                </p>
                <OldAndroidNote text={a.oldAndroid} cta={a.useSite} />
              </>
            ) : (
              <p role="status" className="mt-6 max-w-xl rounded-lg bg-white/10 p-4 text-sm">{a.unavailable}</p>
            )}
          </div>
          {info && (
            <div className="hidden rounded-2xl bg-white p-5 text-center text-ink-900 shadow-xl md:block">
              <div className="mx-auto h-44 w-44 [&>svg]:h-full [&>svg]:w-full" role="img" aria-label="QR code to download the app" dangerouslySetInnerHTML={{ __html: qr }} />
              <p className="mt-3 max-w-44 text-xs text-ink-700">{a.scan}</p>
            </div>
          )}
        </div>
      </section>

      <section className="container-page mt-10 grid gap-4 sm:grid-cols-3">
        {([["check", a.f1], ["chat", a.f2], ["heart", a.f3]] as const).map(([icon, text]) => (
          <div key={text} className="card flex items-center gap-3 p-4">
            <span className="grid h-10 w-10 shrink-0 place-items-center rounded-full bg-brand-50 text-brand-700"><Icon name={icon} className="h-5 w-5" /></span>
            <p className="font-semibold">{text}</p>
          </div>
        ))}
      </section>

      {info && (
        <section id="install" className="container-page mt-10 grid gap-6 md:grid-cols-2">
          <div>
            <h2 className="text-xl font-bold">{a.installTitle}</h2>
            <ol className="mt-4 space-y-4">
              {[a.s1, a.s2, a.s3].map((s, i) => (
                <li key={i} className="flex gap-3">
                  <span className="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-brand-600 text-sm font-bold text-white">{i + 1}</span>
                  <p className="pt-1 text-ink-700">{s}</p>
                </li>
              ))}
            </ol>
          </div>
          <div className="card p-6">
            <h2 className="flex items-center gap-2 text-xl font-bold"><Icon name="shield" className="h-6 w-6 text-brand-600" />{a.safeTitle}</h2>
            <p className="mt-3 text-sm text-ink-700">{a.safe}</p>
            {info.sha256 && (
              <p className="mt-4 text-xs text-ink-500">{a.checksum}:<br /><code className="break-all">{info.sha256}</code></p>
            )}
          </div>
        </section>
      )}

      <section className="container-page mt-8">
        <p className="flex items-start gap-2 rounded-lg bg-ink-100 p-4 text-sm text-ink-700"><Icon name="smartphone" className="mt-0.5 h-4 w-4 shrink-0" />{a.iphone}</p>
      </section>
    </>
  );
}
