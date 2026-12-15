// Plain-language notes shown before a new account is created, so people pick the right kind of account.
// Same text as the website (web/src/lib/role-info.ts).

class RoleInfo {
  const RoleInfo(this.title, this.points, this.titleHi, this.pointsHi);
  final String title, titleHi;
  final List<String> points, pointsHi;
}

const roleInfo = <String, RoleInfo>{
  'tenant': RoleInfo('Account to find a place on rent', ['Search rooms, flats and PGs, and save the ones you like.', 'Chat with owners and see an owner\'s number with a free unlock.', 'You will not get a "Post property" option. If you own a place later, you can add it from your profile.'], 'किराये पर जगह ढूँढने का खाता', ['कमरा, फ़्लैट और पीजी खोजें, पसंद की जगह सेव करें।', 'मालिक से चैट करें, मुफ़्त अनलॉक से मालिक का नंबर देखें।', 'इसमें "प्रॉपर्टी डालें" का विकल्प नहीं मिलेगा। बाद में अपनी जगह देनी हो तो प्रोफ़ाइल से जोड़ सकते हैं।']),
  'roommate': RoleInfo('Account to find a roommate', ['Next, you will make a roommate profile: budget, area, move-in date and habits.', 'We show people who match you, with the reasons.', 'Your mobile number is shared only when you accept someone\'s request.', 'You can also search rooms, flats and PGs with this account.'], 'रूममेट ढूँढने का खाता', ['अगले कदम में आप अपनी रूममेट प्रोफ़ाइल बनाएँगे: बजट, इलाका, शिफ़्ट होने की तारीख़ और आदतें।', 'हम आपसे मेल खाते लोग, कारण के साथ दिखाएँगे।', 'आपका मोबाइल नंबर तभी साझा होगा जब आप किसी का अनुरोध स्वीकार करेंगे।', 'इस खाते से आप कमरा, फ़्लैट और पीजी भी खोज सकते हैं।']),
  'owner': RoleInfo('Account to give your property on rent', ['Post your house, flat or room and manage it from the owner dashboard.', 'People looking for a place will chat with you or call you.', 'Roommate matching is not shown in owner accounts.'], 'अपनी प्रॉपर्टी किराये पर देने का खाता', ['अपना मकान, फ़्लैट या कमरा डालें और मालिक डैशबोर्ड से संभालें।', 'जगह ढूँढने वाले आपसे चैट या कॉल करेंगे।', 'मालिक के खाते में रूममेट वाला विकल्प नहीं दिखता।']),
  'pg_owner': RoleInfo('Account for a PG or hostel', ['Post your PG or hostel with its rooms and beds.', 'Show how many beds are free and update them anytime.', 'Students and working people will contact you.'], 'पीजी या हॉस्टल का खाता', ['अपना पीजी या हॉस्टल, कमरों और बेड के साथ डालें।', 'कितने बेड खाली हैं, दिखाएँ और कभी भी बदलें।', 'छात्र और नौकरी करने वाले आपसे संपर्क करेंगे।']),
  'agent': RoleInfo('Account for a property agent', ['Post properties for owners who have asked you to.', 'Only post a property when the owner has agreed.', 'Your listings show "Agent", so people know you are not the owner.'], 'प्रॉपर्टी एजेंट का खाता', ['उन मालिकों की प्रॉपर्टी डालें जिन्होंने आपसे कहा है।', 'मालिक की मंज़ूरी के बिना कोई प्रॉपर्टी न डालें।', 'आपकी प्रॉपर्टी पर "एजेंट" लिखा दिखेगा, ताकि लोग जानें कि आप मालिक नहीं हैं।']),
};
