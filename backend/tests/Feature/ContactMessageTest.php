<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\User;
use Tests\TestCase;

class ContactMessageTest extends TestCase
{
    private function payload(array $over = []): array
    {
        return array_merge(['name' => 'Ravi Kumar', 'phone' => '98765 43210', 'topic' => 'general', 'message' => 'How do I list my flat for rent?'], $over);
    }

    public function test_anyone_can_send_a_contact_message(): void
    {
        $this->getJson('/api/v1/contact/topics')->assertOk()->assertJsonFragment(['key' => 'fraud']);
        $this->postJson('/api/v1/contact', $this->payload())->assertCreated();
        $this->assertDatabaseHas('contact_messages', ['name' => 'Ravi Kumar', 'phone' => '919876543210', 'status' => 'new', 'user_id' => null]);
    }

    public function test_logged_in_sender_is_linked_and_bad_input_is_rejected(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/api/v1/contact', $this->payload())->assertCreated();
        $this->assertSame($u->id, ContactMessage::first()->user_id);

        $this->postJson('/api/v1/contact', $this->payload(['phone' => '12345']))->assertUnprocessable();
        $this->postJson('/api/v1/contact', $this->payload(['topic' => 'nope']))->assertJsonValidationErrors('topic');
        $this->postJson('/api/v1/contact', $this->payload(['message' => 'hi']))->assertJsonValidationErrors('message');
        $this->postJson('/api/v1/contact', $this->payload(['website' => 'http://spam']))->assertJsonValidationErrors('website');
    }

    public function test_only_staff_see_and_close_messages(): void
    {
        $this->postJson('/api/v1/contact', $this->payload())->assertCreated();
        $id = ContactMessage::first()->id;

        $this->actingAs(User::factory()->withRole('tenant')->create())->getJson('/api/v1/admin/contact-messages')->assertForbidden();

        $admin = User::factory()->withRole('admin')->create();
        $this->actingAs($admin)->getJson('/api/v1/admin/contact-messages')->assertOk()->assertJsonPath('data.0.topic_name', 'General question');
        $this->actingAs($admin)->postJson("/api/v1/admin/contact-messages/{$id}/done", ['reply_note' => 'Called him back'])->assertOk();
        $this->assertDatabaseHas('contact_messages', ['id' => $id, 'status' => 'done', 'handled_by' => $admin->id]);
        $this->actingAs($admin)->getJson('/api/v1/admin/contact-messages')->assertJsonCount(0, 'data');
    }

    public function test_support_whatsapp_number_is_public(): void
    {
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.settings.support_whatsapp', '919839099630');
    }
}
