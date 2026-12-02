<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\Report;
use App\Models\User;
use Tests\TestCase;

class ReportTest extends TestCase
{
    public function test_report_listing_once_and_validation(): void
    {
        $u = User::factory()->create();
        $p = Property::factory()->active()->create();

        $this->actingAs($u)->postJson('/api/v1/reports', ['type' => 'property', 'id' => $p->public_id, 'reason' => 'fake'])->assertCreated();
        $this->actingAs($u)->postJson('/api/v1/reports', ['type' => 'property', 'id' => $p->public_id, 'reason' => 'spam'])->assertStatus(409);
        $this->actingAs($u)->postJson('/api/v1/reports', ['type' => 'user', 'id' => (string) $p->user_id, 'reason' => 'other'])->assertJsonValidationErrors('details');
        $this->actingAs($u)->postJson('/api/v1/reports', ['type' => 'user', 'id' => (string) $u->id, 'reason' => 'spam'])->assertUnprocessable();
        $this->assertDatabaseHas('reports', ['reporter_id' => $u->id, 'reason' => 'fake', 'status' => 'open', 'reportable_id' => $p->id]);
    }

    public function test_only_conversation_participants_can_report_a_message(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $p = Property::factory()->active()->create();
        $conv = $this->actingAs($tenant)->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'Is it available?'])->json('data.conversation_id');
        $this->actingAs($p->owner)->postJson("/api/v1/conversations/{$conv}/messages", ['body' => 'Send advance first!'])->assertCreated();
        $msgId = (string) \App\Models\Message::latest('id')->value('id');

        $this->actingAs(User::factory()->create())->postJson('/api/v1/reports', ['type' => 'message', 'id' => $msgId, 'reason' => 'fraud'])->assertNotFound();
        $this->actingAs($tenant)->postJson('/api/v1/reports', ['type' => 'message', 'id' => $msgId, 'reason' => 'fraud'])->assertCreated();
        $this->assertSame(1, Report::count());
    }
}
