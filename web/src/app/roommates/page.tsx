import type { Metadata } from "next";
import Link from "next/link";
import { getMe } from "@/lib/api";
import { DEFAULT_CITY } from "@/lib/config";
import { Icon } from "@/components/Icon";

export const metadata: Metadata = {
  title: "Find a compatible roommate in Lakhimpur Kheri",
  description: "Match on budget, locality, move-in date and lifestyle. See the reasons behind every compatibility score. Chat only after both agree.",
};

export default async function RoommatesLanding() {
  const me = await getMe();
  const cta = me ? "/dashboard/roommate" : "/login?next=/dashboard/roommate";
  return (
    <div className="container-page py-10">
      <section className="grid items-center gap-8 md:grid-cols-2">
        <div>
          <h1 className="text-3xl font-extrabold sm:text-4xl">Find a roommate who actually fits</h1>
          <p className="mt-3 text-lg text-ink-700">Tell us your budget, preferred mohallas, move-in date and habits. We show who matches — and exactly why.</p>
          <div className="mt-6 flex flex-wrap gap-3">
            <Link href={cta} className="btn-primary"><Icon name="user-plus" className="h-4 w-4" />Create my roommate profile</Link>
            <Link href={`/${DEFAULT_CITY}/rooms-with-roommates`} className="btn-outline">Rooms shared by roommates</Link>
          </div>
        </div>
        <div className="card p-6">
          <p className="text-sm font-semibold text-ink-500">How the score works</p>
          <ul className="mt-3 space-y-2 text-sm">
            {[["Budget overlap", 30], ["Preferred locality", 20], ["Lifestyle — food, smoking, sleep, cleanliness, guests", 25], ["Move-in date", 15], ["Room sharing preference", 10]].map(([l, w]) => (
              <li key={l as string} className="flex items-center gap-3"><span className="w-10 shrink-0 text-right font-bold text-brand-700">{w}</span><span className="h-2 rounded-full bg-brand-500" style={{ width: `${(w as number) * 2}%` }} /><span>{l}</span></li>
            ))}
          </ul>
        </div>
      </section>
      <section className="mt-12 grid gap-4 sm:grid-cols-3">
        {[["shield", "Private by default", "Others see an age band and move-in month — never your exact age, date or phone number."], ["chat", "Number shared only if you accept", "Profiles are visible only to logged-in users. Your mobile number is shared only when you accept a request — then you can call, WhatsApp or chat. Block or report anytime."], ["check", "Honest matching", "Scores compare stated preferences only. They don't guarantee compatibility or safety — meet in public first."]].map(([i, h, d]) => (
          <div key={h} className="card p-5"><Icon name={i} className="h-6 w-6 text-brand-600" /><p className="mt-2 font-semibold">{h}</p><p className="mt-1 text-sm text-ink-700">{d}</p></div>
        ))}
      </section>
    </div>
  );
}
