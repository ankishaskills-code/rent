import { apiGet, getMe } from "@/lib/api";
import { getCities, getLocalities } from "@/lib/catalog";
import { DEFAULT_CITY } from "@/lib/config";
import type { RoommateProfile } from "@/lib/roommate-types";
import { Action } from "@/components/dash/Action";
import { PageHeader } from "@/components/dash/Shell";
import { ProfileForm } from "@/components/roommate/ProfileForm";
import { getTx } from "@/lib/tx";

export default async function EditRoommate() {
  const [me, mine, cities] = await Promise.all([getMe(), apiGet<{ data: RoommateProfile | null }>("roommate/profile", { auth: true }), getCities()]);
  const localities = await getLocalities(mine.data?.city?.slug ?? DEFAULT_CITY);
  const { t } = await getTx();
  return (
    <>
      <PageHeader title={mine.data ? t("Edit roommate profile", "रूममेट प्रोफ़ाइल बदलें") : t("Create roommate profile", "रूममेट प्रोफ़ाइल बनाएँ")} sub={t("Others never see your exact age, your village (until you both connect) or your phone number.", "दूसरों को आपकी सही उम्र, गाँव का नाम (जुड़ने से पहले) या फ़ोन नंबर नहीं दिखता।")}
        action={mine.data ? <Action path="roommate/profile" method="DELETE" label={t("Delete profile", "प्रोफ़ाइल हटाएँ")} confirm={t("Remove your roommate profile?", "अपनी रूममेट प्रोफ़ाइल हटाएँ?")} className="btn-ghost text-red-700" /> : null} />
      <ProfileForm initial={mine.data} cities={cities} localities={localities} defaultName={me?.name ?? ""} />
    </>
  );
}
