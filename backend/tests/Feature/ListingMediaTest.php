<?php

namespace Tests\Feature;

use App\Models\Property;
use App\Models\PropertyMedia;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ListingMediaTest extends TestCase
{
    protected bool $paidPlans = true;

    private User $owner;
    private Property $property;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->owner = User::factory()->withRole('owner')->create();
        $this->property = Property::factory()->create(['user_id' => $this->owner->id]);
    }

    private function upload(UploadedFile $file, string $type = 'image')
    {
        return $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$this->property->public_id}/media", ['file' => $file, 'type' => $type]);
    }

    public function test_image_is_converted_to_webp_variants_and_temp_removed(): void
    {
        $this->upload(UploadedFile::fake()->image('a.jpg', 2400, 1800))->assertCreated();
        $m = PropertyMedia::first();

        $this->assertSame('ready', $m->status);
        $this->assertEqualsCanonicalizing(['thumb', 'medium', 'large'], array_keys($m->variants));
        foreach ($m->variants as $path) {
            Storage::disk('public')->assertExists($path);
            $this->assertStringEndsWith('.webp', $path);
        }
        [$w] = getimagesizefromstring(Storage::disk('public')->get($m->variants['large']));
        $this->assertSame(1600, $w);
        $this->assertTrue($m->is_thumbnail);
        $this->assertSame([], Storage::disk('local')->allFiles('tmp-uploads'));
        $this->assertMatchesRegularExpression('/^[0-9a-f]{16}$/', $m->phash);
    }

    public function test_rejects_non_images_small_images_and_oversize(): void
    {
        $this->upload(UploadedFile::fake()->create('evil.php', 10, 'application/x-php'))->assertJsonValidationErrors('file');
        $this->upload(UploadedFile::fake()->create('fake.jpg', 10, 'image/jpeg'))->assertJsonValidationErrors('file'); // not a real image
        $this->upload(UploadedFile::fake()->image('tiny.jpg', 200, 150))->assertJsonValidationErrors('file');
        $this->upload(UploadedFile::fake()->image('huge.jpg', 1000, 800)->size(9000))->assertJsonValidationErrors('file');
        $this->assertSame(0, PropertyMedia::count());
    }

    public function test_free_plan_limited_to_5_photos_premium_15(): void
    {
        foreach (range(1, 5) as $i) {
            $this->upload(UploadedFile::fake()->image("p{$i}.jpg", 800, 600))->assertCreated();
        }
        $this->upload(UploadedFile::fake()->image('p6.jpg', 800, 600))->assertStatus(402);

        Subscription::create(['user_id' => $this->owner->id, 'property_id' => $this->property->id,
            'plan_id' => SubscriptionPlan::where('code', 'premium_listing')->value('id'),
            'status' => 'active', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDays(30)]);
        $this->upload(UploadedFile::fake()->image('p6.jpg', 800, 600))->assertCreated();
    }

    public function test_video_requires_premium(): void
    {
        $video = UploadedFile::fake()->create('tour.mp4', 2000, 'video/mp4');
        $this->upload($video, 'video')->assertStatus(402);

        Subscription::create(['user_id' => $this->owner->id, 'property_id' => $this->property->id,
            'plan_id' => SubscriptionPlan::where('code', 'premium_listing')->value('id'),
            'status' => 'active', 'starts_at' => now()->subMinute(), 'ends_at' => now()->addDays(30)]);
        $this->upload(UploadedFile::fake()->create('tour.mp4', 2000, 'video/mp4'), 'video')->assertCreated();
        $this->upload(UploadedFile::fake()->create('tour2.mp4', 2000, 'video/mp4'), 'video')->assertUnprocessable();
    }

    public function test_cover_reorder_delete(): void
    {
        $a = $this->upload(UploadedFile::fake()->image('a.jpg', 800, 600))->json('data.id');
        $b = $this->upload(UploadedFile::fake()->image('b.jpg', 800, 600))->json('data.id');
        $base = "/api/v1/owner/properties/{$this->property->public_id}";

        $this->actingAs($this->owner)->patchJson("{$base}/media/{$b}", ['is_thumbnail' => true])->assertOk();
        $this->assertTrue(PropertyMedia::find($b)->is_thumbnail);
        $this->assertFalse(PropertyMedia::find($a)->is_thumbnail);

        $this->actingAs($this->owner)->putJson("{$base}/media-order", ['ids' => [$b, $a]])->assertOk();
        $this->actingAs($this->owner)->putJson("{$base}/media-order", ['ids' => [$b, 999999]])->assertUnprocessable();

        $files = PropertyMedia::find($b)->variants;
        $this->actingAs($this->owner)->deleteJson("{$base}/media/{$b}")->assertOk();
        Storage::disk('public')->assertMissing(array_values($files));
        $this->assertTrue(PropertyMedia::find($a)->is_thumbnail); // cover moves to remaining photo
    }

    public function test_photos_get_labels_with_numbers_on_the_public_page(): void
    {
        $base = "/api/v1/owner/properties/{$this->property->public_id}";
        $ids = [];
        foreach (['bedroom', 'kitchen', 'bedroom', 'other', null] as $i => $room) {
            $ids[$i] = $this->upload(UploadedFile::fake()->image("p{$i}.jpg", 800, 600))->json('data.id');
            if ($room) {
                $this->actingAs($this->owner)->patchJson("{$base}/media/{$ids[$i]}", ['room_type' => $room, 'caption' => $room === 'other' ? '  Pooja   room ' : 'ignored'])
                    ->assertOk()->assertJsonPath('data.room_type', $room);
            }
        }
        $this->assertNull(PropertyMedia::find($ids[0])->caption, 'caption only goes with Other');
        $this->assertSame('Pooja room', PropertyMedia::find($ids[3])->caption);

        // Owner view has the raw label; config lists the choices.
        $this->actingAs($this->owner)->getJson($base)->assertJsonPath('data.media.1.room_type', 'kitchen');
        $this->assertSame('bedroom', $this->getJson('/api/v1/config')->json('data.photo_labels.0.key'));

        $this->property->forceFill(['status' => Property::ACTIVE, 'published_at' => now(), 'expires_at' => now()->addDays(30)])->save();
        $media = $this->getJson('/api/v1/properties/'.strtolower($this->property->public_id))->assertOk()->json('data.media');
        $this->assertSame(['Bedroom 1', 'Kitchen', 'Bedroom 2', 'Pooja room', null], array_column($media, 'label'));
        $this->assertSame('बेडरूम 1', $media[0]['label_hi']);

        // Clearing a label, and bad input.
        $this->actingAs($this->owner)->patchJson("{$base}/media/{$ids[1]}", ['room_type' => null])->assertOk();
        $this->assertNull(PropertyMedia::find($ids[1])->room_type);
        $this->actingAs($this->owner)->patchJson("{$base}/media/{$ids[1]}", ['room_type' => 'jacuzzi'])->assertUnprocessable();
        $this->actingAs($this->owner)->patchJson("{$base}/media/{$ids[1]}", ['room_type' => 'other', 'caption' => 'call 9839012345'])->assertUnprocessable();
        $this->actingAs($this->owner)->patchJson("{$base}/media/{$ids[1]}", ['room_type' => 'other', 'caption' => str_repeat('a', 31)])->assertUnprocessable();
        // Labelling doesn't change the cover.
        $this->assertTrue(PropertyMedia::find($ids[0])->is_thumbnail);
    }

    public function test_cannot_manage_media_of_another_listing(): void
    {
        $other = Property::factory()->create();
        $m = $other->media()->create(['type' => 'image', 'status' => 'ready', 'disk' => 'public', 'path' => 'x', 'variants' => []]);

        $this->actingAs($this->owner)->postJson("/api/v1/owner/properties/{$other->public_id}/media", ['file' => UploadedFile::fake()->image('a.jpg', 800, 600)])->assertForbidden();
        // media id from another listing under my listing URL
        $this->actingAs($this->owner)->deleteJson("/api/v1/owner/properties/{$this->property->public_id}/media/{$m->id}")->assertNotFound();
    }

    public function test_same_photo_on_another_owners_listing_is_flagged(): void
    {
        $img = UploadedFile::fake()->image('same.jpg', 800, 600);
        $copy = UploadedFile::fake()->image('same2.jpg', 800, 600); // identical blank image → identical hash
        $this->upload($img)->assertCreated();

        $agent = User::factory()->withRole('agent')->create();
        $p2 = Property::factory()->create(['user_id' => $agent->id]);
        $this->actingAs($agent)->postJson("/api/v1/owner/properties/{$p2->public_id}/media", ['file' => $copy])->assertCreated();
        $this->assertNotNull(PropertyMedia::where('property_id', $p2->id)->value('duplicate_of_media_id'));
    }
}
