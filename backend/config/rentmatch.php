<?php

return [
    'brand' => env('APP_NAME', 'RentMyGhar'),
    'country' => 'IN',
    'currency' => 'INR',
    'phone_country_code' => '91',

    // Roles a user may pick when self-registering. Admin roles are never self-assignable.
    // 'agent' is no longer offered at sign-up; admins can still give it. See AuthController::agentToOwner().
    // agent = property dealer (plots, shops, land, buildings — for sale or rent)
    'self_registration_roles' => ['tenant', 'owner', 'pg_owner', 'agent'],

    'otp' => [
        'length' => (int) env('OTP_LENGTH', 6),
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),
        'max_per_phone_per_hour' => 5,
        'max_per_ip_per_hour' => 20,
    ],

    // How phone numbers are verified at login:
    //   server   — we generate the OTP and send it through the SMS driver below (MSG91 needs DLT registration).
    //   firebase — Firebase Authentication sends the SMS; we verify the Firebase ID token it returns.
    'auth' => [
        'phone_provider' => env('AUTH_PHONE_PROVIDER', 'server'),
        // How the Android app checks "not a robot" with Firebase. 'web': our tick-box page inside the app
        // (works for apps installed from the website and on any Wi-Fi). 'native': Google's invisible check,
        // which only works well for apps installed from the Play Store.
        'app_phone_check' => env('APP_PHONE_CHECK', 'web') === 'native' ? 'native' : 'web',
        'firebase' => [
            'project_id' => env('FIREBASE_PROJECT_ID', env('FCM_PROJECT_ID')),
            // Public web-app config from the Firebase console (safe to send to browsers).
            'api_key' => env('FIREBASE_WEB_API_KEY'),
            'auth_domain' => env('FIREBASE_AUTH_DOMAIN'),
            'app_id' => env('FIREBASE_WEB_APP_ID'),
            // Local development only: the Firebase Auth emulator (e.g. 127.0.0.1:9099). Ignored in production.
            'emulator_host' => env('FIREBASE_AUTH_EMULATOR_HOST'),
        ],
    ],

    'sms' => [
        'driver' => env('SMS_DRIVER', 'log'),
        'msg91' => [
            'auth_key' => env('MSG91_AUTH_KEY'),
            'template_id' => env('MSG91_TEMPLATE_ID'),
        ],
        'twilio' => [
            'sid' => env('TWILIO_SID'),
            'token' => env('TWILIO_TOKEN'),
            'from' => env('TWILIO_FROM'),
        ],
    ],

    'super_admin' => [
        'phone' => env('SUPER_ADMIN_PHONE'),
        'name' => env('SUPER_ADMIN_NAME', 'Super Admin'),
        'password' => env('SUPER_ADMIN_PASSWORD'),
    ],

    // Firebase Cloud Messaging (HTTP v1). Service-account JSON lives outside the repo.
    'fcm' => [
        'project_id' => env('FCM_PROJECT_ID'),
        'credentials' => env('FCM_CREDENTIALS_PATH'),
    ],

    'razorpay' => [
        'key_id' => env('RAZORPAY_KEY_ID'),
        'key_secret' => env('RAZORPAY_KEY_SECRET'),
        'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
    ],
];
