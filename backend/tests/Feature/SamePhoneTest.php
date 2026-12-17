<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use App\Models\User;
use App\Services\Devices\DeviceLinks;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** A new SIM on the same phone is a new account, but it shares that phone's 3 free listings. */
class SamePhoneTest extends TestCase
{
    protected bool $paidPlans = true;

    private const PHONE = 'a1b2c3d4e5f60718';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        Cache::forget('settings.all');
    }

    private function submit(User $owner, int $n, string $device = self::PHONE)
    {
        $h = ['X-Device-Id' => $device];
        $id = $this->actingAs($owner)->withHeaders($h)->postJson('/api/v1/owner/properties', [
            'category_id' => PropertyCategory::where('slug', '2-bhk')->value('id'),
            'locality_id' => Locality::where('slug', 'kashi-nagar')->value('id'),
            'title' => "2 BHK independent floor number {$n}",
            'description' => 'Spacious 2 BHK with balcony, 24x7 water, near the main market and schools.',
            'address' => "House {$n}, Kashi Nagar main road",
            'rent' => 900000, 'furnishing' => 'unfurnished', 'bedrooms' => 2, 'bathrooms' => 1, 'available_from' => now()->addDay()->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->actingAs($owner)->withHeaders($h)->post("/api/v1/owner/properties/{$id}/media", ['file' => UploadedFile::fake()->image('a.jpg', 1200, 800)])->assertCreated();

        return $this->actingAs($owner)->withHeaders($h)->postJson("/api/v1/owner/properties/{$id}/submit");
    }

    public function test_second_number_on_same_phone_shares_the_free_listings(): void
    {
        $first = User::factory()->withRole('owner')->create();
        $second = User::factory()->withRole('owner')->create();
        foreach ([1, 2, 3] as $n) {
            $this->submit($first, $n)->assertOk();
        }
        // The new number logs in fine, but the phone's 3 free listings are already used.
        $this->submit($second, 4)->assertStatus(402)->assertJsonPath('errors.plan.0', fn ($m) => str_contains($m, 'counted per phone'));
        $this->assertSame(0, Property::where('user_id', $second->id)->where('status', 'active')->count());

        // A different phone gets its own 3.
        $third = User::factory()->withRole('owner')->create();
        $this->submit($third, 5, 'ffffeeee99990000')->assertOk();
    }

    public function test_skip_review_listings_are_also_counted_per_phone(): void
    {
        $first = User::factory()->withRole('owner')->create();
        foreach ([1, 2, 3] as $n) {
            $this->submit($first, $n)->assertOk();
        }
        $second = User::factory()->withRole('owner')->create();
        \App\Models\Subscription::create(['user_id' => $second->id, 'plan_id' => \App\Models\SubscriptionPlan::where('code', 'business')->value('id'),
            'status' => 'active', 'starts_at' => now()->subDay(), 'ends_at' => now()->addDays(29)]);
        $this->submit($second, 4)->assertOk();
        $this->assertSame('pending', Property::where('user_id', $second->id)->sole()->status);
    }

    public function test_device_id_is_stored_only_as_a_hash_and_bad_ids_are_ignored(): void
    {
        $u = User::factory()->withRole('owner')->create();
        $this->actingAs($u)->withHeaders(['X-Device-Id' => self::PHONE])->getJson('/api/v1/me')->assertOk();
        $this->assertDatabaseMissing('user_devices', ['device_hash' => self::PHONE]);
        $this->assertSame(1, \DB::table('user_devices')->where('user_id', $u->id)->count());

        $v = User::factory()->withRole('owner')->create();
        $this->actingAs($v)->withHeaders(['X-Device-Id' => "bad id'; drop"])->getJson('/api/v1/me')->assertOk();
        $this->assertSame(0, \DB::table('user_devices')->where('user_id', $v->id)->count());
        $this->assertSame([$v->id], DeviceLinks::sharedUserIds($v));
    }

    public function test_admin_sees_same_phone_flag(): void
    {
        $a = User::factory()->withRole('owner')->create();
        $b = User::factory()->withRole('owner')->create();
        foreach ([$a, $b] as $u) {
            $this->actingAs($u)->withHeaders(['X-Device-Id' => self::PHONE])->getJson('/api/v1/me')->assertOk();
        }
        $this->flushHeaders(); // the admin uses a different device
        $admin = User::factory()->withRole('super_admin')->create();
        $this->actingAs($admin)->getJson("/api/v1/admin/users/{$a->id}")->assertOk()
            ->assertJsonPath('data.same_phone.0.id', $b->id);
        $row = collect($this->actingAs($admin)->getJson('/api/v1/admin/users?per_page=100')->assertOk()->json('data'))->firstWhere('id', $a->id);
        $this->assertSame(1, $row['same_phone_accounts']);
    }
}
