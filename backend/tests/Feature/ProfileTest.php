<?php

namespace Tests\Feature;

use App\Models\City;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    public function test_update_profile_and_tenant_details(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $city = City::first();

        $this->actingAs($u)->patchJson('/api/v1/me', [
            'name' => 'Rahul K', 'email' => 'rahul@example.com', 'locale' => 'hi',
            'tenant_profile' => ['gender' => 'male', 'occupation_type' => 'working', 'preferred_city_id' => $city->id],
        ])->assertOk()->assertJsonPath('data.name', 'Rahul K')->assertJsonPath('data.locale', 'hi')
            ->assertJsonPath('data.tenant_profile.preferred_city_id', $city->id);
    }

    public function test_email_must_be_unique_and_gstin_validated(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $u = User::factory()->withRole('owner')->create();
        $u->ownerProfile()->create(['type' => 'owner']);

        $this->actingAs($u)->patchJson('/api/v1/me', ['email' => 'taken@example.com'])->assertJsonValidationErrors('email');
        $this->actingAs($u)->patchJson('/api/v1/me', ['owner_profile' => ['gstin' => 'BADGSTIN']])
            ->assertJsonValidationErrors('owner_profile.gstin');
        $this->actingAs($u)->patchJson('/api/v1/me', ['owner_profile' => ['gstin' => '09AAACH7409R1ZZ']])->assertOk();
    }

    public function test_tenant_can_add_owner_role_but_not_admin(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($u)->postJson('/api/v1/me/roles', ['role' => 'owner'])->assertOk()
            ->assertJsonPath('data.roles', ['tenant', 'owner']);
        $this->assertNotNull($u->fresh()->ownerProfile);
        $this->actingAs($u)->postJson('/api/v1/me/roles', ['role' => 'admin'])->assertJsonValidationErrors('role');
    }

    public function test_agent_is_no_longer_offered_and_an_old_app_asking_for_it_gets_owner(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($u)->postJson('/api/v1/me/roles', ['role' => 'agent'])->assertOk()
            ->assertJsonPath('data.roles', ['tenant', 'owner']);
        $this->assertFalse($u->fresh()->hasRole('agent'));
        $this->assertNotContains('agent', config('rentmatch.self_registration_roles'));
    }

    public function test_avatar_upload_validates_file_type(): void
    {
        Storage::fake('public');
        $u = User::factory()->create();

        $this->actingAs($u)->postJson('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->create('x.php', 10, 'application/x-php')])
            ->assertJsonValidationErrors('avatar');
        $this->actingAs($u)->postJson('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('me.jpg', 300, 300)])
            ->assertOk();
        Storage::disk('public')->assertExists($u->fresh()->avatar_path);
    }

    public function test_account_deletion_request_and_cancel_by_login(): void
    {
        $u = User::factory()->withRole('tenant')->create(['phone' => '919811111111']);
        $token = $u->createToken('x')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/v1/me', ['reason' => 'Found a flat'])->assertOk();
        $this->assertSame('deletion_requested', $u->fresh()->status);
        $this->assertSame(0, $u->tokens()->count());

        $this->postJson('/api/v1/auth/otp/send', ['phone' => '9811111111']);
        $this->postJson('/api/v1/auth/otp/verify', ['phone' => '9811111111', 'code' => $this->sms->lastCodeFor('919811111111')])->assertOk();
        $this->assertSame('active', $u->fresh()->status);
    }

    public function test_phone_is_not_mass_assignable_via_profile_update(): void
    {
        $u = User::factory()->create(['phone' => '919822222222']);
        $this->actingAs($u)->patchJson('/api/v1/me', ['name' => 'Ok Name', 'phone' => '919833333333', 'status' => 'active'])->assertOk();
        $this->assertSame('919822222222', $u->fresh()->phone);
    }
}
