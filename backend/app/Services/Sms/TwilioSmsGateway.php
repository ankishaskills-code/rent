<?php

namespace App\Services\Sms;

use Illuminate\Support\Facades\Http;
use RuntimeException;

class TwilioSmsGateway implements SmsGateway
{
    public function __construct(private string $sid, private string $token, private string $from) {}

    public function sendOtp(string $phone, string $code): void
    {
        $brand = config('rentmatch.brand');
        $response = Http::timeout(10)
            ->withBasicAuth($this->sid, $this->token)
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->sid}/Messages.json", [
                'To' => '+'.$phone,
                'From' => $this->from,
                'Body' => "{$code} is your {$brand} verification code. It expires in ".config('rentmatch.otp.ttl_minutes').' minutes. Do not share it.',
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('Twilio SMS send failed: '.$response->status());
        }
    }
}
