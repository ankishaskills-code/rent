<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\Admin\OutreachController;
use App\Models\OutreachContact;
use App\Models\User;
use Tests\TestCase;

class OutreachTest extends TestCase
{
    public function test_import_dedupes_and_skips_existing_users(): void
    {
        $admin = User::factory()->withRole('admin')->create();
        User::factory()->create(['phone' => '919800000111']);
        $text = "Ramesh: +91 98390 77001\n9839077002\n09839077003, 919839077001 (again)\n~Sunil 98000 00111 user\nbad 12345 and 5123456789";
        $this->actingAs($admin)->postJson('/api/v1/admin/outreach/import', ['numbers' => $text, 'source' => 'Rent group'])
            ->assertOk()->assertJson(['added' => 3, 'already_in_list' => 0, 'already_users' => 1]);
        $this->assertSame(['919839077001', '919839077002', '919839077003'], OutreachContact::orderBy('phone')->pluck('phone')->all());
        $this->assertSame('Rent group', OutreachContact::first()->source);
        // Importing again adds nothing.
        $this->actingAs($admin)->postJson('/api/v1/admin/outreach/import', ['numbers' => $text])->assertJson(['added' => 0, 'already_in_list' => 3]);
    }

    public function test_one_by_one_flow_closed_numbers_and_daily_limit(): void
    {
        $admin = User::factory()->withRole('admin')->create();
        $this->actingAs($admin)->postJson('/api/v1/admin/outreach/import', ['numbers' => "9839077001\n9839077002"])->assertOk();

        $first = $this->actingAs($admin)->getJson('/api/v1/admin/outreach/next')->assertJsonPath('remaining', 2)->json('data');
        $this->actingAs($admin)->postJson("/api/v1/admin/outreach/{$first['id']}/messaged")->assertOk()->assertJsonPath('data.status', 'messaged');
        // Said no: never offered again, and re-importing doesn't bring it back.
        $second = $this->actingAs($admin)->getJson('/api/v1/admin/outreach/next')->json('data');
        $this->assertNotSame($first['id'], $second['id']);
        $this->actingAs($admin)->patchJson("/api/v1/admin/outreach/{$second['id']}", ['status' => 'do_not_contact'])->assertOk();
        $this->actingAs($admin)->getJson('/api/v1/admin/outreach/next')->assertJsonPath('data', null);
        $this->actingAs($admin)->postJson('/api/v1/admin/outreach/import', ['numbers' => '9839077002'])->assertJson(['added' => 0]);

        // Daily limit on first messages.
        OutreachContact::where('id', $first['id'])->update(['messaged_at' => now()]);
        for ($i = 1; $i < OutreachController::DAILY_LIMIT; $i++) {
            OutreachContact::create(['phone' => '9170000000'.str_pad((string) $i, 2, '0', STR_PAD_LEFT), 'status' => 'messaged', 'messaged_at' => now()]);
        }
        $extra = OutreachContact::create(['phone' => '919999999998', 'status' => 'new']);
        $this->actingAs($admin)->postJson("/api/v1/admin/outreach/{$extra->id}/messaged")->assertStatus(429);
        $this->assertSame('new', $extra->fresh()->status);

        $stats = $this->actingAs($admin)->getJson('/api/v1/admin/outreach')->assertOk()->json('stats');
        $this->assertSame(OutreachController::DAILY_LIMIT, $stats['messaged_today']);
    }

    public function test_only_staff_with_permission(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($owner)->getJson('/api/v1/admin/outreach')->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/admin/outreach/import', ['numbers' => '9839077001'])->assertForbidden();
    }
}
