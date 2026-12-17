<?php

namespace App\Support;

/** Hindi names for seeded amenities and property sub-types (shown when the site is in Hindi). */
class HindiNames
{
    public const AMENITIES = [
        'air-conditioner' => 'एसी', 'cooler' => 'कूलर', 'geyser' => 'गीज़र', 'wardrobe' => 'अलमारी', 'bed' => 'बेड',
        'study-table' => 'स्टडी टेबल', 'attached-bathroom' => 'अटैच बाथरूम', 'balcony' => 'बालकनी',
        'modular-kitchen' => 'मॉड्यूलर किचन', 'refrigerator' => 'फ्रिज', 'microwave' => 'माइक्रोवेव', 'ro-water' => 'आरओ पानी',
        'gas-connection' => 'गैस कनेक्शन', 'meals-included' => 'खाना शामिल',
        'lift' => 'लिफ़्ट', 'power-backup' => 'पावर बैकअप', 'covered-parking' => 'ढकी पार्किंग', 'gym' => 'जिम', 'garden' => 'बगीचा',
        'housekeeping' => 'साफ़-सफ़ाई सेवा', 'laundry' => 'कपड़े धुलाई', 'wi-fi' => 'वाई-फ़ाई',
        'cctv' => 'सीसीटीवी', 'security-guard' => 'सिक्योरिटी गार्ड', 'gated-society' => 'गेट वाली सोसाइटी', 'fire-safety' => 'आग से सुरक्षा',
        'biometric-entry' => 'बायोमेट्रिक एंट्री', 'warden' => 'वार्डन',
        'tv' => 'टीवी', 'washing-machine' => 'वॉशिंग मशीन', 'inverter' => 'इन्वर्टर', 'pet-friendly' => 'पालतू जानवर की अनुमति',
        'near-metro' => 'मेट्रो के पास', 'near-market' => 'बाज़ार के पास',
    ];

    public const CATEGORIES = [
        '1-bhk' => '1 BHK', '2-bhk' => '2 BHK', '3-bhk' => '3 BHK', '4-bhk' => '4 BHK',
        'independent-house' => 'अलग मकान', 'villa' => 'विला',
        'single-flat' => 'सिंगल फ्लैट', 'shared-flat' => 'साझा फ्लैट',
        'single-room' => 'सिंगल कमरा', 'double-sharing-room' => 'डबल शेयरिंग कमरा', 'triple-sharing-room' => 'ट्रिपल शेयरिंग कमरा',
        'multiple-sharing-room' => 'मल्टी शेयरिंग कमरा',
        'boys-pg' => 'लड़कों का पीजी', 'girls-pg' => 'लड़कियों का पीजी', 'coliving-pg' => 'को-लिविंग पीजी',
        'working-professionals-pg' => 'नौकरी वालों का पीजी', 'student-pg' => 'छात्रों का पीजी',
        'boys-hostel' => 'लड़कों का हॉस्टल', 'girls-hostel' => 'लड़कियों का हॉस्टल', 'coliving-space' => 'को-लिविंग स्पेस',
        'residential-plot' => 'आवासीय प्लॉट', 'commercial-plot' => 'कमर्शियल प्लॉट', 'agricultural-land' => 'खेती की ज़मीन',
        'house-building' => 'मकान / बिल्डिंग', 'shop-showroom' => 'दुकान / शोरूम', 'office-space' => 'ऑफ़िस', 'warehouse-godown' => 'गोदाम',
        'male-roommate' => 'पुरुष रूममेट', 'female-roommate' => 'महिला रूममेट', 'any-roommate' => 'कोई भी उपयुक्त रूममेट',
    ];
}
