<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Log;
use RuntimeException;

/** Development-only driver: writes OTPs to the log. Refuses to run in production. */
class LogSmsGateway implements SmsGateway
{
    public function sendOtp(string $phone, string $code): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('The log SMS driver cannot be used in production. Configure SMS_DRIVER.');
        }

        Log::channel('single')->info("[DEV OTP] {$phone}: {$code}");
    }
}
