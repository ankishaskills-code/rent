/** Plain-language notes shown before a new account is created, so people pick the right kind of account. */
export type RoleInfo = { title: string; points: string[]; titleHi: string; pointsHi: string[] };

export const ROLE_INFO: Record<string, RoleInfo> = {
  tenant: {
    title: "Account to find a place on rent",
    points: [
      "Search rooms, flats and PGs, and save the ones you like.",
      "Chat with owners and see an owner's number with a free unlock.",
      "You will not get a \"Post property\" option. If you own a place later, you can add it from your profile.",
    ],
    titleHi: "किराये पर जगह ढूँढने का खाता",
    pointsHi: [
      "कमरा, फ़्लैट और पीजी खोजें, पसंद की जगह सेव करें।",
      "मालिक से चैट करें, मुफ़्त अनलॉक से मालिक का नंबर देखें।",
      "इसमें \"प्रॉपर्टी डालें\" का विकल्प नहीं मिलेगा। बाद में अपनी जगह देनी हो तो प्रोफ़ाइल से जोड़ सकते हैं।",
    ],
  },
  roommate: {
    title: "Account to find a roommate",
    points: [
      "Next, you will make a roommate profile: budget, area, move-in date and habits.",
      "We show people who match you, with the reasons.",
      "Your mobile number is shared only when you accept someone's request.",
      "You can also search rooms, flats and PGs with this account.",
    ],
    titleHi: "रूममेट ढूँढने का खाता",
    pointsHi: [
      "अगले कदम में आप अपनी रूममेट प्रोफ़ाइल बनाएँगे: बजट, इलाका, शिफ़्ट होने की तारीख़ और आदतें।",
      "हम आपसे मेल खाते लोग, कारण के साथ दिखाएँगे।",
      "आपका मोबाइल नंबर तभी साझा होगा जब आप किसी का अनुरोध स्वीकार करेंगे।",
      "इस खाते से आप कमरा, फ़्लैट और पीजी भी खोज सकते हैं।",
    ],
  },
  owner: {
    title: "Account to give your property on rent",
    points: [
      "Post your house, flat or room and manage it from the owner dashboard.",
      "People looking for a place will chat with you or call you.",
      "Roommate matching is not shown in owner accounts.",
    ],
    titleHi: "अपनी प्रॉपर्टी किराये पर देने का खाता",
    pointsHi: [
      "अपना मकान, फ़्लैट या कमरा डालें और मालिक डैशबोर्ड से संभालें।",
      "जगह ढूँढने वाले आपसे चैट या कॉल करेंगे।",
      "मालिक के खाते में रूममेट वाला विकल्प नहीं दिखता।",
    ],
  },
  pg_owner: {
    title: "Account for a PG or hostel",
    points: [
      "Post your PG or hostel with its rooms and beds.",
      "Show how many beds are free and update them anytime.",
      "Students and working people will contact you.",
    ],
    titleHi: "पीजी या हॉस्टल का खाता",
    pointsHi: [
      "अपना पीजी या हॉस्टल, कमरों और बेड के साथ डालें।",
      "कितने बेड खाली हैं, दिखाएँ और कभी भी बदलें।",
      "छात्र और नौकरी करने वाले आपसे संपर्क करेंगे।",
    ],
  },
  agent: {
    title: "Account for a property dealer",
    points: [
      "Post plots, land, shops, offices and buildings — for sale or for rent.",
      "Only post a property when its owner has agreed.",
      "Buyers and tenants will chat with you or call you.",
    ],
    titleHi: "प्रॉपर्टी डीलर का खाता",
    pointsHi: [
      "प्लॉट, ज़मीन, दुकान, ऑफ़िस और बिल्डिंग डालें — बेचने या किराये के लिए।",
      "मालिक की मंज़ूरी के बिना कोई प्रॉपर्टी न डालें।",
      "ख़रीदार और किरायेदार आपसे चैट या कॉल करेंगे।",
    ],
  },
};
