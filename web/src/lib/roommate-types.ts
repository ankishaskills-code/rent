export type Lifestyle = { food: string; smoking: string; drinking: string; sleep_schedule: string; study_hours?: string | null; cleanliness: number; guests: string; pets_ok: boolean; languages: string[] | null };
export type RoommateProfile = {
  id: number; user_id: number; display_name: string; photo_url: string | null; age: number | null; age_band: string; gender: string; looking_for_gender: string;
  occupation: string | null; occupation_type: string; city: { id: number; name: string; slug: string } | null; budget_min: number; budget_max: number;
  move_in_date: string | null; move_in_month: string; move_in?: string; move_in_when?: string | null;
  qualification?: string | null; qualification_subject?: string | null; activities?: string[]; course?: string | null; college?: string | null;
  exams?: string[]; exam_other?: string | null; coaching?: string | null; home_state?: string | null; home_district?: string | null; home_village?: string | null; sharing_pref: string; has_room: boolean; linked_listing: { id: string; title: string; url_path: string } | null;
  localities: { id: number; name: string; slug: string }[]; lifestyle: Lifestyle | null; intro: string | null; is_visible: boolean | null;
};
export type Match = { score: number; breakdown: Record<string, number>; reasons: string[]; cautions: string[] };
export type Connection = { id: number; status: string; direction: "sent" | "received"; message: string | null;
  with: { user_id: number; profile_id: number | null; display_name: string; phone?: string | null; whatsapp_url?: string | null; home?: string | null }; conversation_id: number | null; created_at: string };
