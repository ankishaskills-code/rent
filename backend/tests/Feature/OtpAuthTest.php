<?php

namespace Tests\Feature;

use App\Models\OtpCode;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Tests\TestCase;

class OtpAuthTest extends TestCase
{
    private const PHONE = '9876543210';
    private const NORMALISED = '919876543210';

    private function sendOtp(array $extra = []): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/auth/otp/send', ['phone' => self::PHONE] + $extra);
    }

    public function test_new_user_registers_with_otp_and_gets_token_and_role(): void
    {
        $this->sendOtp()->assertOk()->assertJson(['is_registered' => false]);
        $code = $this->sms->lastCodeFor(self::NORMALISED);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $code);

        // The OTP is stored only as a hash.
        $this->assertDatabaseMissing('otp_codes', ['code_hash' => $code]);

        $res = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => self::PHONE, 'code' => $code, 'name' => 'Asha Verma', 'role' => 'owner', 'device_name' => 'Pixel 8',
        ])->assertCreated()->assertJsonPath('is_new_user', true)->assertJsonPath('user.roles', ['owner']);

        $user = User::where('phone', self::NORMALISED)->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertNotNull($user->ownerProfile);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.registered', 'subject_id' => $user->id]);

        $this->withToken($res->json('token'))->getJson('/api/v1/me')
            ->assertOk()->assertJsonPath('data.phone', self::NORMALISED);
    }

    public function test_existing_user_logs_in_with_otp(): void
    {
        User::factory()->withRole('tenant')->create(['phone' => self::NORMALISED]);
        $this->sendOtp()->assertJson(['is_registered' => true]);

        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $this->sms->lastCodeFor(self::NORMALISED)])
            ->assertOk()->assertJsonPath('is_new_user', false);
        $this->assertSame(1, User::count());
    }

    public function test_old_app_signing_up_as_agent_becomes_owner(): void
    {
        $this->sendOtp()->assertOk();
        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => self::PHONE, 'code' => $this->sms->lastCodeFor(self::NORMALISED), 'name' => 'Asha Verma', 'role' => 'agent',
        ])->assertCreated()->assertJsonPath('user.roles', ['owner']);
    }

    public function test_roommate_sign_up_is_remembered_and_shown_as_roommate(): void
    {
        $this->sendOtp()->assertOk();
        $res = $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => self::PHONE, 'code' => $this->sms->lastCodeFor(self::NORMALISED), 'name' => 'Raj', 'role' => 'tenant', 'signup_as' => 'roommate',
        ])->assertCreated()->assertJsonPath('user.roles', ['tenant'])->assertJsonPath('user.looking_for_roommate', true);
        $this->withToken($res->json('token'))->getJson('/api/v1/me')->assertJsonPath('data.looking_for_roommate', true);

        // A plain tenant is not a roommate until they make a roommate profile.
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($u)->getJson('/api/v1/me')->assertJsonPath('data.looking_for_roommate', false);
    }

    public function test_cannot_self_register_as_admin(): void
    {
        $this->sendOtp();
        $this->postJson('/api/v1/auth/otp/verify', [
            'phone' => self::PHONE, 'code' => $this->sms->lastCodeFor(self::NORMALISED), 'role' => 'super_admin',
        ])->assertUnprocessable()->assertJsonValidationErrors('role');
    }

    public function test_otp_can_only_be_used_once(): void
    {
        $this->sendOtp();
        $code = $this->sms->lastCodeFor(self::NORMALISED);
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])->assertCreated();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])->assertUnprocessable();
    }

    public function test_wrong_otp_counts_attempts_and_locks_after_max(): void
    {
        $this->sendOtp();
        $right = $this->sms->lastCodeFor(self::NORMALISED);
        $wrong = $right === '000000' ? '111111' : '000000';
        $this->withoutMiddleware(ThrottleRequests::class); // isolate OTP lockout from route throttling

        for ($i = 4; $i >= 1; $i--) {
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $wrong])
                ->assertUnprocessable()->assertJsonPath('message', "Incorrect OTP. {$i} attempt(s) left.");
        }
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $wrong])->assertUnprocessable();
        $this->assertSame(5, OtpCode::first()->attempts);

        // Even the correct code is refused once locked.
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $right])->assertStatus(429);
        $this->assertSame(0, User::count());
    }

    public function test_expired_otp_is_rejected(): void
    {
        $this->sendOtp();
        $code = $this->sms->lastCodeFor(self::NORMALISED);
        $this->travel(6)->minutes();
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $code])
            ->assertUnprocessable()->assertJsonPath('message', 'OTP expired or not found. Please request a new one.');
    }

    public function test_resend_cooldown_and_hourly_cap(): void
    {
        $this->sendOtp()->assertOk();
        $this->sendOtp()->assertStatus(429)->assertHeader('Retry-After');

        // Hourly cap per phone (5) — simulate earlier sends past the cooldown.
        DB::table('otp_codes')->update(['created_at' => now()->subMinutes(10)]);
        foreach (range(1, 4) as $_) {
            OtpCode::create(['phone' => self::NORMALISED, 'purpose' => 'auth', 'code_hash' => 'x', 'expires_at' => now()])
                ->forceFill(['created_at' => now()->subMinutes(5)])->save();
        }
        $this->sendOtp()->assertStatus(429)->assertJsonPath('message', 'Too many OTP requests for this number. Try again later.');
    }

    public function test_new_otp_invalidates_previous_one(): void
    {
        $this->sendOtp();
        $first = $this->sms->lastCodeFor(self::NORMALISED);
        $this->travel(61)->seconds();
        $this->sendOtp();
        $second = $this->sms->lastCodeFor(self::NORMALISED);

        if ($first !== $second) {
            $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $first])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => self::PHONE, 'code' => $second])->assertCreated();
    }

    public function test_otp_send_route_is_throttled_per_ip(): void
    {
        foreach (['9000000001', '9000000002', '9000000003'] as $p) {
            $this->postJson('/api/v1/auth/otp/send', ['phone' => $p])->assertOk();
        }
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9000000004'])->assertStatus(429);
    }

    public function test_invalid_phone_rejected(): void
    {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '12345'])->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->assertEmpty($this->sms->sent);
    }

    public function test_log_sms_driver_refuses_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        $this->expectException(\RuntimeException::class);
        (new \App\Services\Sms\LogSmsGateway)->sendOtp(self::NORMALISED, '123456');
    }
}
