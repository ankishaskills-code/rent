import { apiGet, getMe } from "@/lib/api";
import { getCities, getLocalities } from "@/lib/catalog";
import { DEFAULT_CITY } from "@/lib/config";
import type { RoommateProfile } from "@/lib/roommate-types";
import { Action } from "@/components/dash/Action";
import { PageHeader } from "@/components/dash/Shell";
import { ProfileForm } from "@/components/roommate/ProfileForm";

export default async function EditRoommate() {
  const [me, mine, cities] = await Promise.all([getMe(), apiGet<{ data: RoommateProfile | null }>("roommate/profile", { auth: true }), getCities()]);
  const localities = await getLocalities(mine.data?.city?.slug ?? DEFAULT_CITY);
  return (
    <>
      <PageHeader title={mine.data ? "Edit roommate profile" : "Create roommate profile"} sub="Others never see your exact age, move-in date or phone number."
        action={mine.data ? <Action path="roommate/profile" method="DELETE" label="Delete profile" confirm="Remove your roommate profile?" className="btn-ghost text-red-700" /> : null} />
      <ProfileForm initial={mine.data} cities={cities} localities={localities} defaultName={me?.name ?? ""} />
    </>
  );
}
