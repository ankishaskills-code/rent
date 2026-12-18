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

    public function test_suggestion_box_works_for_visitors_and_members_and_shows_in_admin(): void
    {
        $this->postJson('/api/v1/suggestions', ['message' => 'Please add a map view', 'rating' => 4, 'source' => 'web_home'])->assertCreated();
        $this->assertDatabaseHas('contact_messages', ['topic' => 'suggestion', 'rating' => 4, 'source' => 'web_home', 'phone' => null, 'user_id' => null]);

        $this->postJson('/api/v1/suggestions', ['message' => 'Call me back', 'phone' => '9876543210', 'source' => 'app_home'])->assertCreated();
        $this->assertDatabaseHas('contact_messages', ['message' => 'Call me back', 'phone' => '919876543210', 'rating' => null]);

        $this->postJson('/api/v1/suggestions', ['message' => 'Nice work here', 'phone' => '123', 'source' => 'web_home'])->assertUnprocessable();

        $u = User::factory()->create(['name' => 'Asha', 'phone' => '919811122233']);
        $this->actingAs($u)->postJson('/api/v1/suggestions', ['message' => 'Great app, thanks', 'rating' => 5, 'source' => 'app_account'])->assertCreated();
        $this->assertDatabaseHas('contact_messages', ['user_id' => $u->id, 'name' => 'Asha', 'phone' => '919811122233']);

        $this->postJson('/api/v1/suggestions', ['message' => 'hi', 'source' => 'web_home'])->assertJsonValidationErrors('message');
        $this->postJson('/api/v1/suggestions', ['message' => 'Nice work here', 'rating' => 9, 'source' => 'web_home'])->assertJsonValidationErrors('rating');
        $this->postJson('/api/v1/suggestions', ['message' => 'Nice work here', 'source' => 'elsewhere'])->assertJsonValidationErrors('source');
        // The Contact us form doesn't offer the suggestion topic.
        $this->getJson('/api/v1/contact/topics')->assertJsonMissing(['key' => 'suggestion']);

        $this->app['auth']->forgetGuards(); // the sanctum guard remembers Asha between test requests
        $admin = User::factory()->withRole('admin')->create();
        $this->actingAs($admin)->getJson('/api/v1/admin/contact-messages')->assertOk()
            ->assertJsonPath('data.0.topic_name', 'Suggestion box')->assertJsonPath('data.0.rating', 4)->assertJsonPath('data.0.source_name', 'Website home');
    }

    public function test_suggestions_are_limited_per_day(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/suggestions', ['message' => "Idea number $i", 'source' => 'web_home'])->assertCreated();
        }
        $this->postJson('/api/v1/suggestions', ['message' => 'One more idea', 'source' => 'web_home'])->assertStatus(429);
    }
}
