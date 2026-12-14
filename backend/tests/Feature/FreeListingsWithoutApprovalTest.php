<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Each owner's first 3 listings go live at once; the 4th onward waits for an admin. */
class FreeListingsWithoutApprovalTest extends TestCase
{
    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Cache::forget('settings.all');
        $this->owner = User::factory()->withRole('owner')->create();
        // A paid plan so the active-listing limit doesn't get in the way of the 4th listing.
        Subscription::create(['user_id' => $this->owner->id, 'plan_id' => SubscriptionPlan::where('code', 'business')->value('id'),
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29)]);
    }

    private function submitNew(int $n): string
    {
        $id = $this->actingAs($this->owner)->postJson('/api/v1/owner/properties', [
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => "2 BHK independent floor number {$n}",
            'description' => 'Spacious 2 BHK with balcony, 24x7 water, near the main market and schools.',
            'address' => "House {$n}, Kashi Nagar main road",
            'rent' => 900000, 'furnishing' => 'unfurnished', 'bedrooms' => 2, 'bathrooms' => 1, 'available_from' => now()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->actingAs($this->owner)->post("/api/v1/owner/properties/{$id}/media", ['file' => UploadedFile::fake()->image('a.jpg', 1200, 800)])->assertCreated();
        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$id}/submit")->assertOk();

        return $id;
    }

    private function listingStatus(string $id): string
    {
        return Property::where('public_id', strtoupper($id))->orWhere('public_id', $id)->sole()->status;
    }

    public function test_first_three_go_live_fourth_waits_for_approval(): void
    {
        $ids = array_map(fn ($n) => $this->submitNew($n), [1, 2, 3, 4]);
        $this->assertSame(['active', 'active', 'active', 'pending'], array_map(fn ($id) => $this->listingStatus($id), $ids));
    }

    public function test_deleting_a_listing_does_not_reset_the_count(): void
    {
        $ids = array_map(fn ($n) => $this->submitNew($n), [1, 2, 3]);
        $this->actingAs($this->owner)->deleteJson("/api/v1/owner/properties/{$ids[0]}")->assertSuccessful();
        $this->assertSame('pending', $this->listingStatus($this->submitNew(4)));
    }

    public function test_edits_to_free_listings_stay_live_but_later_ones_go_to_review(): void
    {
        $ids = array_map(fn ($n) => $this->submitNew($n), [1, 2, 3]);
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$ids[0]}", ['rent' => 950000])->assertOk();
        $this->assertSame('active', $this->listingStatus($ids[0]));

        // An admin approves the 4th; editing its rent later sends it back to review.
        $fourth = $this->submitNew(4);
        $admin = User::factory()->withRole('super_admin')->create();
        $this->actingAs($admin)->postJson("/api/v1/admin/listings/{$fourth}/approve")->assertOk();
        $this->actingAs($this->owner)->patchJson("/api/v1/owner/properties/{$fourth}", ['rent' => 950000])->assertOk();
        $this->assertSame('pending', $this->listingStatus($fourth));
    }

    public function test_setting_zero_reviews_all_and_approval_off_reviews_none(): void
    {
        Setting::where('key', 'listings_without_approval')->update(['value' => json_encode(0)]);
        Cache::forget('settings.all');
        $this->assertSame('pending', $this->listingStatus($this->submitNew(1)));

        Setting::where('key', 'require_approval')->update(['value' => json_encode(false)]);
        Cache::forget('settings.all');
        $this->assertSame('active', $this->listingStatus($this->submitNew(2)));
    }

    public function test_free_plan_now_allows_three_listings(): void
    {
        $this->assertSame(3, SubscriptionPlan::where('code', 'free')->value('max_active_listings'));
    }
}
