<?php

return [
    'brand' => env('APP_NAME', 'RentMatch'),
    'country' => 'IN',
    'currency' => 'INR',
    'phone_country_code' => '91',

    // Roles a user may pick when self-registering. Admin roles are never self-assignable.
    'self_registration_roles' => ['tenant', 'owner', 'pg_owner', 'agent'],

    'otp' => [
        'length' => (int) env('OTP_LENGTH', 6),
        'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('OTP_MAX_ATTEMPTS', 5),
        'resend_seconds' => (int) env('OTP_RESEND_SECONDS', 60),
        'max_per_phone_per_hour' => 5,
        'max_per_ip_per_hour' => 20,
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
