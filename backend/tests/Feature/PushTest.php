<?php

namespace Tests\Feature;

use App\Models\DeviceToken;
use App\Models\Property;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PushTest extends TestCase
{
    private string $saPath;

    protected function setUp(): void
    {
        parent::setUp();
        // Throwaway service account with a freshly generated key.
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        openssl_pkey_export($key, $pem);
        $this->saPath = tempnam(sys_get_temp_dir(), 'sa');
        file_put_contents($this->saPath, json_encode(['client_email' => 'push@test.iam.gserviceaccount.com', 'private_key' => $pem]));
        config(['rentmatch.fcm' => ['project_id' => 'rentmatch-test', 'credentials' => $this->saPath]]);
        Http::fake([
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
            'fcm.googleapis.com/*' => function ($req) {
                return $req['message']['token'] === 'dead-token'
                    ? Http::response(['error' => ['status' => 'NOT_FOUND', 'details' => [['errorCode' => 'UNREGISTERED']]]], 404)
                    : Http::response(['name' => 'projects/rentmatch-test/messages/1']);
            },
        ]);
    }

    protected function tearDown(): void
    {
        @unlink($this->saPath);
        parent::tearDown();
    }

    public function test_device_registration_moves_between_users_and_unregisters(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        $this->actingAs($a)->postJson('/api/v1/devices', ['token' => 'tok-1', 'platform' => 'android'])->assertOk();
        $this->actingAs($b)->postJson('/api/v1/devices', ['token' => 'tok-1', 'platform' => 'android'])->assertOk();
        $this->assertSame($b->id, DeviceToken::where('token', 'tok-1')->value('user_id'));
        $this->assertSame(1, DeviceToken::count());
        $this->actingAs($b)->deleteJson('/api/v1/devices', ['token' => 'tok-1'])->assertOk();
        $this->assertSame(0, DeviceToken::count());
        $this->actingAs($a)->postJson('/api/v1/devices', ['token' => 'x', 'platform' => 'symbian'])->assertJsonValidationErrors('platform');
    }

    public function test_enquiry_sends_push_with_signed_jwt_and_cleans_dead_tokens(): void
    {
        $p = Property::factory()->active()->create();
        $this->actingAs($p->owner)->postJson('/api/v1/devices', ['token' => 'good-token', 'platform' => 'android']);
        $this->actingAs($p->owner)->postJson('/api/v1/devices', ['token' => 'dead-token', 'platform' => 'android']);
        app('auth')->forgetGuards();

        $tenant = User::factory()->withRole('tenant')->create();
        $this->actingAs($tenant)->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'Is this available?'])->assertCreated();

        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'oauth2.googleapis.com')) {
                return false;
            }
            [$h, $c, $s] = explode('.', $r['assertion']);
            $claims = json_decode(base64_decode(strtr($c, '-_', '+/')), true);

            return $r['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer' && $claims['scope'] === 'https://www.googleapis.com/auth/firebase.messaging' && $s !== '';
        });
        Http::assertSent(fn ($r) => str_contains($r->url(), 'projects/rentmatch-test/messages:send')
            && $r['message']['token'] === 'good-token' && $r['message']['data']['event'] === 'new_enquiry'
            && $r->hasHeader('Authorization', 'Bearer ya29.test'));
        $this->assertSame(['good-token'], DeviceToken::pluck('token')->all()); // dead token removed
        $this->assertSame(1, $p->owner->notifications()->count());           // in-app still stored
    }

    public function test_push_can_be_turned_off_per_event(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $p = Property::factory()->active()->create(['user_id' => $owner->id]);
        $this->actingAs($owner)->postJson('/api/v1/devices', ['token' => 'good-token', 'platform' => 'android']);
        $this->actingAs($owner)->putJson('/api/v1/me/notification-preferences', ['event' => 'new_enquiry', 'channel' => 'push', 'enabled' => false])
            ->assertOk()->assertJsonFragment(['event' => 'new_enquiry', 'push' => false]);
        app('auth')->forgetGuards();

        $this->actingAs(User::factory()->create())->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'Is this available?'])->assertCreated();
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'messages:send'));
        $this->assertSame(1, $owner->notifications()->count());
    }

    public function test_nothing_is_sent_when_fcm_not_configured(): void
    {
        config(['rentmatch.fcm' => ['project_id' => null, 'credentials' => null]]);
        $p = Property::factory()->active()->create();
        DeviceToken::forceCreate(['user_id' => $p->user_id, 'token' => 'good-token', 'platform' => 'android']);
        $this->actingAs(User::factory()->create())->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'Is this available?'])->assertCreated();
        Http::assertNothingSent();
        $this->assertSame(1, $p->owner->notifications()->count());
    }
}
