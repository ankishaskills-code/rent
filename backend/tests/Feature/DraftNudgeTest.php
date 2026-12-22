<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Drafts left for a day: complete ones are submitted for the owner; incomplete ones get at most 3 reminders. */
class DraftNudgeTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->owner = User::factory()->withRole('owner')->create();
    }

    private function draft(bool $photo): Property
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', [
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => '2 BHK floor near the main market',
            'description' => 'Spacious 2 BHK with balcony, 24x7 water, near the main market and schools.',
            'address' => 'House 4, Kashi Nagar main road',
            'rent' => 900000, 'furnishing' => 'unfurnished', 'bedrooms' => 2, 'bathrooms' => 1, 'available_from' => now()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        if ($photo) {
            $this->actingAs($this->owner)->post("/api/v1/owner/properties/{$id}/media", ['file' => UploadedFile::fake()->image('a.jpg', 1200, 800)])->assertCreated();
        }
        app('auth')->forgetGuards();

        return Property::where('public_id', strtoupper($id))->orWhere('public_id', $id)->sole();
    }

    private function nudge(): void
    {
        $this->artisan('listings:nudge-drafts')->assertSuccessful();
    }

    public function test_complete_draft_left_a_day_goes_live_and_owner_is_told(): void
    {
        Notification::fake();
        $p = $this->draft(photo: true);
        $this->assertSame('draft', $p->fresh()->status);

        $this->nudge(); // edited just now: left alone
        $this->assertSame('draft', $p->fresh()->status);

        $this->travel(25)->hours();
        $this->nudge();
        $this->assertSame('active', $p->fresh()->status);
        Notification::assertSentTo($this->owner, ActivityNotification::class, fn ($n) => $n->event === 'listing_reminder' && str_contains($n->title, 'लाइव'));
    }

    public function test_incomplete_draft_gets_three_reminders_at_most_saying_what_is_missing(): void
    {
        Notification::fake();
        $p = $this->draft(photo: false);
        $sent = fn () => Notification::sent($this->owner, ActivityNotification::class)->count();

        $this->travel(25)->hours();
        $this->nudge();
        $this->assertSame(1, $sent());
        Notification::assertSentTo($this->owner, ActivityNotification::class, fn ($n) => str_contains($n->body, 'फ़ोटो') && ($n->data['link'] ?? null) === '/owner/listings');
        $this->nudge(); // same day: no second reminder
        $this->assertSame(1, $sent());

        foreach (range(1, 10) as $_) {
            $this->travel(1)->days();
            $this->nudge();
        }
        $this->assertSame(3, $sent());
        $this->assertSame('draft', $p->fresh()->status);
    }

    public function test_hidden_or_suspended_owners_are_left_alone(): void
    {
        Notification::fake();
        $this->draft(photo: false);
        $this->owner->forceFill(['profile_hidden' => true])->save();
        $this->travel(3)->days();
        $this->nudge();
        Notification::assertNothingSentTo($this->owner);
    }
}
