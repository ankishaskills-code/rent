<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class PasswordAndSessionTest extends TestCase
{
    private function user(array $attrs = []): User
    {
        return User::factory()->withRole('tenant')->create(['phone' => '919812345678', 'password' => 'Secret123'] + $attrs);
    }

    public function test_password_login_success_and_failure(): void
    {
        $this->user();
        $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'wrong-pass1'])
            ->assertUnprocessable()->assertJsonValidationErrors('phone');
        $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'Secret123'])
            ->assertOk()->assertJsonStructure(['token', 'user' => ['id', 'roles']]);
    }

    public function test_account_ip_lockout_after_five_failures(): void
    {
        $this->user();
        // Disable route throttling to prove the controller's own phone+IP lockout.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        foreach (range(1, 5) as $_) {
            $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'wrong-pass1'])->assertUnprocessable();
        }
        $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'Secret123'])->assertStatus(429);
        // A different IP is not locked out.
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.1.1'])
            ->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'Secret123'])->assertOk();
    }

    public function test_passwords_are_hashed(): void
    {
        $u = $this->user();
        $this->assertNotSame('Secret123', $u->getRawOriginal('password'));
        $this->assertTrue(password_verify('Secret123', $u->getRawOriginal('password')));
    }

    public function test_forgot_password_does_not_reveal_unknown_numbers(): void
    {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9000000001', 'purpose' => 'reset_password'])
            ->assertOk()->assertJsonPath('message', 'If this number is registered, an OTP has been sent.');
        $this->assertEmpty($this->sms->sent);
    }

    public function test_forgot_password_reset_revokes_all_tokens(): void
    {
        $u = $this->user();
        $u->createToken('old-device');
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9812345678', 'purpose' => 'reset_password'])->assertOk();

        $this->postJson('/api/v1/auth/password/reset', [
            'phone' => '9812345678', 'code' => $this->sms->lastCodeFor('919812345678'),
            'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertOk();

        $this->assertSame(0, $u->tokens()->count());
        $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'NewPass456'])->assertOk();
    }

    public function test_auth_otp_cannot_be_used_for_password_reset(): void
    {
        $this->user();
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9812345678'])->assertOk();
        $this->postJson('/api/v1/auth/password/reset', [
            'phone' => '9812345678', 'code' => $this->sms->lastCodeFor('919812345678'),
            'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertUnprocessable();
    }

    public function test_change_password_requires_current_and_signs_out_other_devices(): void
    {
        $u = $this->user();
        $u->createToken('other');
        $token = $u->createToken('this')->plainTextToken;

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'nope', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertUnprocessable();

        $this->withToken($token)->putJson('/api/v1/me/password', [
            'current_password' => 'Secret123', 'password' => 'NewPass456', 'password_confirmation' => 'NewPass456',
        ])->assertOk();
        $this->assertSame(['this'], $u->tokens()->pluck('name')->all());
    }

    public function test_sessions_list_revoke_and_logout(): void
    {
        $u = $this->user();
        $other = $u->createToken('tablet');
        $token = $u->createToken('phone')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/auth/sessions')->assertOk()->assertJsonCount(2, 'data');
        $this->withToken($token)->deleteJson('/api/v1/auth/sessions/'.$other->accessToken->id)->assertOk();
        $this->withToken($token)->deleteJson('/api/v1/auth/sessions/999999')->assertNotFound();
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, $u->tokens()->count());
    }

    public function test_cannot_revoke_another_users_session(): void
    {
        $u = $this->user();
        $victim = User::factory()->create();
        $victimToken = $victim->createToken('x');
        $this->withToken($u->createToken('a')->plainTextToken)
            ->deleteJson('/api/v1/auth/sessions/'.$victimToken->accessToken->id)->assertNotFound();
        $this->assertSame(1, $victim->tokens()->count());
    }

    public function test_suspended_user_is_blocked(): void
    {
        $u = $this->user();
        $token = $u->createToken('x')->plainTextToken;
        $u->forceFill(['status' => 'suspended'])->save();

        $this->withToken($token)->getJson('/api/v1/me')->assertForbidden()->assertJsonPath('code', 'account_suspended');
        $this->postJson('/api/v1/auth/login', ['phone' => '9812345678', 'password' => 'Secret123'])->assertForbidden();
    }

    public function test_unauthenticated_requests_rejected(): void
    {
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }
}
