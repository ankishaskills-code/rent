<?php

namespace Tests\Support;

use App\Services\Sms\SmsGateway;

class FakeSmsGateway implements SmsGateway
{
    /** @var array<int, array{phone:string, code:string}> */
    public array $sent = [];

    public function sendOtp(string $phone, string $code): void
    {
        $this->sent[] = ['phone' => $phone, 'code' => $code];
    }

    public function lastCodeFor(string $phone): ?string
    {
        foreach (array_reverse($this->sent) as $s) {
            if ($s['phone'] === $phone) {
                return $s['code'];
            }
        }

        return null;
    }
}
