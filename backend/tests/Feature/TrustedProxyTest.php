<?php

namespace Tests\Feature;

use Tests\TestCase;

class TrustedProxyTest extends TestCase
{
    public function test_rate_limit_uses_forwarded_ip_from_trusted_proxy(): void
    {
        // Two visitors behind the same (trusted) Next.js server each get their own OTP budget.
        foreach (['9000000011', '9000000012', '9000000013'] as $p) {
            $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'])
                ->postJson('/api/v1/auth/otp/send', ['phone' => $p])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '203.0.113.5'])
            ->postJson('/api/v1/auth/otp/send', ['phone' => '9000000014'])->assertStatus(429);
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.7'])
            ->postJson('/api/v1/auth/otp/send', ['phone' => '9000000015'])->assertOk();
    }

    public function test_untrusted_client_cannot_spoof_forwarded_ip(): void
    {
        foreach (['9000000021', '9000000022', '9000000023'] as $i => $p) {
            $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9', 'HTTP_X_FORWARDED_FOR' => "10.0.0.{$i}"])
                ->postJson('/api/v1/auth/otp/send', ['phone' => $p])->assertOk();
        }
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.9', 'HTTP_X_FORWARDED_FOR' => '10.9.9.9'])
            ->postJson('/api/v1/auth/otp/send', ['phone' => '9000000024'])->assertStatus(429);
    }
}
