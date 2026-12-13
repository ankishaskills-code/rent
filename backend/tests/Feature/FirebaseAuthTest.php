<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Auth\FirebaseTokenVerifier;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FirebaseAuthTest extends TestCase
{
    private const PROJECT = 'rentmatch-test';

    private \OpenSSLAsymmetricKey $key;

    private string $cert = '';

    protected function setUp(): void
    {
        parent::setUp();
        config(['rentmatch.auth.phone_provider' => 'firebase', 'rentmatch.auth.firebase.project_id' => self::PROJECT,
            'rentmatch.auth.firebase.emulator_host' => null]);

        $this->key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => 'securetoken'], $this->key);
        openssl_x509_export(openssl_csr_sign($csr, null, $this->key, 1), $this->cert);
        Http::fake([FirebaseTokenVerifier::CERTS_URL => Http::response(['kid-1' => $this->cert], 200, ['Cache-Control' => 'public, max-age=3600'])]);
    }

    private function token(array $override = [], array $header = [], ?\OpenSSLAsymmetricKey $key = null): string
    {
        $b64 = fn ($v) => rtrim(strtr(base64_encode(is_string($v) ? $v : json_encode($v)), '+/', '-_'), '=');
        $now = time();
        $claims = array_merge([
            'iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT,
            'auth_time' => $now - 5, 'iat' => $now - 5, 'exp' => $now + 3600, 'sub' => 'uid-123',
            'phone_number' => '+919839012345', 'firebase' => ['sign_in_provider' => 'phone', 'identities' => ['phone' => ['+919839012345']]],
        ], $override);
        $input = $b64(array_merge(['alg' => 'RS256', 'kid' => 'kid-1', 'typ' => 'JWT'], $header)).'.'.$b64($claims);
        openssl_sign($input, $sig, $key ?? $this->key, OPENSSL_ALGO_SHA256);

        return $input.'.'.$b64($sig);
    }

    public function test_config_tells_clients_to_use_firebase_without_secrets(): void
    {
        config(['rentmatch.auth.firebase.api_key' => 'AIza-public', 'rentmatch.auth.firebase.app_id' => '1:2:web:3']);
        $this->getJson('/api/v1/config')->assertOk()
            ->assertJsonPath('data.auth.phone_provider', 'firebase')->assertJsonPath('data.auth.app_phone_check', 'web')
            ->assertJsonPath('data.auth.firebase.projectId', self::PROJECT)
            ->assertJsonPath('data.auth.firebase.apiKey', 'AIza-public')
            ->assertJsonMissingPath('data.auth.firebase.credentials');
    }

    public function test_new_number_asks_for_name_then_registers_with_same_token(): void
    {
        $t = $this->token();
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $t])->assertOk()
            ->assertJson(['needs_signup' => true, 'phone' => '+919839012345'])->assertJsonMissing(['token' => true]);
        $this->assertDatabaseMissing('users', ['phone' => '919839012345']);

        $res = $this->postJson('/api/v1/auth/firebase', ['id_token' => $t, 'name' => 'Neha Singh', 'role' => 'owner'])->assertCreated()
            ->assertJson(['is_new_user' => true]);
        $this->assertNotEmpty($res->json('token'));
        $user = User::where('phone', '919839012345')->firstOrFail();
        $this->assertNotNull($user->phone_verified_at);
        $this->assertTrue($user->hasRole('owner'));
    }

    public function test_existing_user_logs_in(): void
    {
        $u = User::create(['phone' => '919839012345', 'name' => 'Ramesh']);
        $u->assignRole('tenant');
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $this->token()])->assertOk()
            ->assertJson(['is_new_user' => false])->assertJsonPath('user.name', 'Ramesh');
    }

    /** Google can't be reached from the server (seen live: a DNS lookup timing out). */
    private function googleUnreachable(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);
        Http::fake([FirebaseTokenVerifier::CERTS_URL => fn () => throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Resolving timed out after 10001 milliseconds')]);
    }

    public function test_scheduled_refresh_keeps_logins_working_when_google_is_unreachable(): void
    {
        $this->artisan('firebase:refresh-keys')->expectsOutputToContain('refreshed')->assertSuccessful();
        \Illuminate\Support\Facades\Cache::forget('firebase.securetoken.certs'); // the short-lived copy expired
        $this->googleUnreachable();

        $u = User::create(['phone' => '919839012345', 'name' => 'Ramesh']);
        $u->assignRole('tenant');
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $this->token()])->assertOk()->assertJsonPath('user.name', 'Ramesh');
    }

    public function test_unreachable_google_with_no_saved_keys_gives_a_clear_message_not_a_crash(): void
    {
        $this->googleUnreachable();
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $this->token()])->assertStatus(503)
            ->assertJsonPath('message', 'Login is busy right now. Please try again in a minute.');
        $this->artisan('firebase:refresh-keys')->expectsOutputToContain('Could not reach Google')->assertSuccessful();
    }

    public function test_bad_tokens_are_rejected(): void
    {
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $other = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $valid = $this->token();
        [$h, $p] = explode('.', $valid);
        $cases = [
            'wrong key' => $this->token([], [], $other),
            'unknown kid' => $this->token([], ['kid' => 'nope']),
            'alg none' => $h === '' ? '' : rtrim(strtr(base64_encode(json_encode(['alg' => 'none'])), '+/', '-_'), '=').".$p.",
            'expired' => $this->token(['exp' => time() - 3600]),
            'future iat' => $this->token(['iat' => time() + 3600]),
            'other project' => $this->token(['aud' => 'someone-else']),
            'other issuer' => $this->token(['iss' => 'https://securetoken.google.com/someone-else']),
            'empty sub' => $this->token(['sub' => '']),
            'email login' => $this->token(['firebase' => ['sign_in_provider' => 'password'], 'phone_number' => null]),
            'tampered phone' => $h.'.'.rtrim(strtr(base64_encode(json_encode(['phone_number' => '+919999999999'] + json_decode(base64_decode(strtr($p, '-_', '+/')), true))), '+/', '-_'), '=').'.'.explode('.', $valid)[2],
            'garbage' => 'abc.def',
        ];
        foreach ($cases as $name => $t) {
            $this->postJson('/api/v1/auth/firebase', ['id_token' => $t, 'name' => 'X Y'])->assertStatus(422)->assertJsonValidationErrors('id_token');
        }
        $this->assertSame(0, User::count(), 'no account may be created from a bad token');
    }

    public function test_non_indian_number_cannot_sign_up(): void
    {
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $this->token(['phone_number' => '+14155550100']), 'name' => 'Sam'])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');
    }

    public function test_server_otp_is_switched_off_and_firebase_off_when_server_mode(): void
    {
        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9839012345'])->assertStatus(409)->assertJson(['code' => 'use_firebase']);
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9839012345', 'code' => '123456'])->assertStatus(409);

        config(['rentmatch.auth.phone_provider' => 'server']);
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $this->token(), 'name' => 'Neha'])->assertNotFound();
        $this->assertSame(0, User::count());
    }

    public function test_password_reset_needs_token_for_the_same_number(): void
    {
        $u = User::create(['phone' => '919839012345', 'name' => 'Ramesh']);
        $old = $u->createToken('x')->plainTextToken;
        $body = ['phone' => '9839012345', 'password' => 'newpass123', 'password_confirmation' => 'newpass123'];

        $this->postJson('/api/v1/auth/password/reset', $body + ['id_token' => $this->token(['phone_number' => '+919839099999'])])
            ->assertStatus(422)->assertJsonValidationErrors('id_token');
        $this->postJson('/api/v1/auth/password/reset', $body + ['id_token' => $this->token()])->assertOk();
        $this->postJson('/api/v1/auth/login', ['phone' => '9839012345', 'password' => 'newpass123'])->assertOk();
        $this->assertSame(1, $u->fresh()->tokens()->count(), 'old sessions were signed out');
    }

    public function test_emulator_tokens_only_outside_production(): void
    {
        $b64 = fn ($v) => rtrim(strtr(base64_encode(json_encode($v)), '+/', '-_'), '=');
        $now = time();
        $unsigned = $b64(['alg' => 'none', 'typ' => 'JWT']).'.'.$b64(['iss' => 'https://securetoken.google.com/'.self::PROJECT, 'aud' => self::PROJECT,
            'auth_time' => $now, 'iat' => $now, 'exp' => $now + 3600, 'sub' => 'u', 'phone_number' => '+919839012345',
            'firebase' => ['sign_in_provider' => 'phone']]).'.';

        config(['rentmatch.auth.firebase.emulator_host' => '127.0.0.1:9099']);
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $unsigned, 'name' => 'Dev User'])->assertCreated();

        User::query()->forceDelete();
        $this->app['env'] = 'production';
        $this->postJson('/api/v1/auth/firebase', ['id_token' => $unsigned, 'name' => 'Dev User'])->assertStatus(422);
        $this->assertSame(0, User::count());
    }

    public function test_firebase_logins_from_different_people_are_not_throttled_together(): void
    {
        foreach (range(0, 7) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])
                ->postJson('/api/v1/auth/firebase', ['id_token' => $this->token(['phone_number' => "+91983901000$i", 'sub' => "u$i"]), 'name' => 'User '.$i])
                ->assertCreated();
        }
    }
}
