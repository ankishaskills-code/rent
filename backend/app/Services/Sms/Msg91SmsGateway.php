<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** MSG91 OTP API (requires a DLT-approved template containing the ##OTP## variable). */
class Msg91SmsGateway implements SmsGateway
{
    public function __construct(private string $authKey, private string $templateId) {}

    public function sendOtp(string $phone, string $code): void
    {
        $response = Http::timeout(10)
            ->withHeaders(['authkey' => $this->authKey])
            ->post('https://control.msg91.com/api/v5/otp', [
                'template_id' => $this->templateId,
                'mobile' => $phone,
                'otp' => $code,
            ]);

        if (! $response->successful() || $response->json('type') === 'error') {
            throw new RuntimeException('MSG91 OTP send failed: '.$response->status());
        }
    }
}
