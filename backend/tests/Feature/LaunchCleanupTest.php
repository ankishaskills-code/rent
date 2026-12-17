<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Property;
use App\Models\User;
use Tests\TestCase;

class LaunchCleanupTest extends TestCase
{
    public function test_removes_test_accounts_but_keeps_the_real_owner_and_admins(): void
    {
        $real = User::factory()->withRole('owner')->create(['phone' => '919415558340']);
        $admin = User::factory()->withRole('super_admin')->create();
        $mine = Property::factory()->active()->create(['user_id' => $real->id]);

        $dummyOwner = User::factory()->withRole('owner')->create();
        $dummyListing = Property::factory()->active()->create(['user_id' => $dummyOwner->id]);
        $dummyTenant = User::factory()->withRole('tenant')->create();
        // A test tenant chats with the real owner, and with the test owner.
        $this->actingAs($dummyTenant)->postJson("/api/v1/properties/{$mine->public_id}/enquiries", ['message' => 'Is this available?'])->assertSuccessful();
        $this->actingAs($dummyTenant)->postJson("/api/v1/properties/{$dummyListing->public_id}/enquiries", ['message' => 'Is this available?'])->assertSuccessful();
        $this->assertSame(2, Conversation::count());

        // Dry run deletes nothing.
        $this->artisan('launch:cleanup', ['--keep' => ['9415558340']])->assertSuccessful();
        $this->assertSame(4, User::count());

        // Unknown number: refuses.
        $this->artisan('launch:cleanup', ['--keep' => ['9999999999'], '--yes' => true])->assertFailed();
        $this->assertSame(4, User::count());

        $this->artisan('launch:cleanup', ['--keep' => ['9415558340'], '--yes' => true])->assertSuccessful();
        $this->assertEqualsCanonicalizing([$real->id, $admin->id], User::withTrashed()->pluck('id')->all());
        $this->assertSame([$mine->id], Property::withTrashed()->pluck('id')->all());
        $this->assertSame(0, Conversation::count()); // the only chats were with the test tenant
        $this->getJson('/api/v1/properties?city=lakhimpur-kheri')->assertOk()->assertJsonCount(1, 'data');
    }
}
