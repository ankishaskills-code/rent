/** Ready-made WhatsApp messages from the RentMyGhar team, worded for where each user is. */
const SITE = "https://rentmyghar.com";
const CITY = "lakhimpur-kheri";

export type WaUser = {
  name: string | null; phone: string; status: string; roles: string[]; roommate?: boolean;
  listings_count?: number; drafts_count?: number;
};

export type WaKind = "owner_new" | "owner_draft" | "owner_live" | "roommate" | "tenant";

const OWNER_ROLES = ["owner", "pg_owner", "agent"];
const STAFF_ROLES = ["admin", "super_admin"];

/** Which message fits this user; null for staff and accounts that are not active. */
export function waKind(u: WaUser): WaKind | null {
  if (u.status !== "active" || u.roles.some((r) => STAFF_ROLES.includes(r))) return null;
  if (u.roles.some((r) => OWNER_ROLES.includes(r))) {
    if ((u.listings_count ?? 0) > 0) return "owner_live";
    return (u.drafts_count ?? 0) > 0 ? "owner_draft" : "owner_new";
  }
  return u.roommate ? "roommate" : "tenant";
}

export const WA_LABEL: Record<WaKind, string> = {
  owner_new: "Owner · no listing", owner_draft: "Owner · draft left", owner_live: "Owner · has listings",
  roommate: "Roommate seeker", tenant: "Renter",
};

const SIGN = "— टीम RentMyGhar";

export function waText(u: WaUser, kind: WaKind): string {
  const hi = u.name ? `नमस्ते ${u.name} जी 🙏` : "नमस्ते 🙏";
  const body: Record<WaKind, string> = {
    owner_new: `RentMyGhar पर जुड़ने के लिए धन्यवाद। आपका कमरा/मकान अभी लिस्ट नहीं हुआ है। लिस्टिंग डालना बिल्कुल मुफ़्त है और 2 मिनट लगते हैं: ${SITE}/owner/listings/new\n\nअगर आप चाहें तो कमरे की 4–5 फ़ोटो, किराया और पता यहीं WhatsApp पर भेज दीजिए, हम आपकी लिस्टिंग डाल देंगे।`,
    owner_draft: `आपने RentMyGhar पर लिस्टिंग शुरू की थी, पर वह अभी अधूरी है। बस बाकी जानकारी भर दीजिए, लिस्टिंग डालना बिल्कुल मुफ़्त है: ${SITE}/owner/listings\n\nअगर आप चाहें तो कमरे की फ़ोटो, किराया और पता यहीं WhatsApp पर भेज दीजिए, हम आपकी लिस्टिंग पूरी कर देंगे।`,
    owner_live: `RentMyGhar पर अपनी लिस्टिंग डालने के लिए धन्यवाद 👍\nकिरायेदारों के messages का जल्दी जवाब देने से कमरा जल्दी किराये पर उठता है। कमरा उठ जाए तो लिस्टिंग में "Rented" दबा दें: ${SITE}/owner/listings\n\nकोई और कमरा या मकान खाली हो तो वह भी मुफ़्त में डाल सकते हैं। कोई दिक्कत हो तो यहीं बताइए।`,
    roommate: `RentMyGhar पर जुड़ने के लिए धन्यवाद। रूममेट ढूँढने के लिए अपनी रूममेट प्रोफ़ाइल पूरी कर लें, ताकि सही लोग आपसे जुड़ सकें: ${SITE}/dashboard/roommate\n\nलखीमपुर खीरी के रूममेट यहाँ देखें: ${SITE}/roommates\nकोई मदद चाहिए तो यहीं बताइए।`,
    tenant: `RentMyGhar पर जुड़ने के लिए धन्यवाद। लखीमपुर खीरी में किराये का कमरा, मकान या PG यहाँ देखें, बिना ब्रोकर के: ${SITE}/${CITY}\n\nपसंद का कमरा अभी न मिले तो खोज के नीचे "मुझे बताएँ" दबा दें, नई लिस्टिंग आते ही आपको सूचना मिल जाएगी। कोई मदद चाहिए तो यहीं बताइए।`,
  };
  return `${hi}\n${body[kind]}\n${SIGN}`;
}

/** The number (digits with country code) and message for this user, or null when no message fits. */
export function waMessage(u: WaUser): { phone: string; text: string; kind: WaKind } | null {
  const kind = waKind(u);
  const phone = u.phone.replace(/\D/g, "");
  return kind && phone ? { phone, text: waText(u, kind), kind } : null;
}
