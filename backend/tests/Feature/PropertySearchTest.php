<?php

namespace Tests\Feature;

use App\Models\Amenity;
use App\Models\Locality;
use App\Models\Property;
use App\Models\PropertyCategory;
use Tests\TestCase;

class PropertySearchTest extends TestCase
{
    private function make(array $attrs): Property
    {
        return Property::factory()->active()->create($attrs);
    }

    private function ids($res): array
    {
        return array_column($res->assertOk()->json('data'), 'id');
    }

    public function test_filters(): void
    {
        $kashi = Locality::where('slug', 'kashi-nagar')->first();
        $bahadur = Locality::where('slug', 'bahadur-nagar')->first();
        $cat = fn ($s) => PropertyCategory::where('slug', $s)->value('id');

        $a = $this->make(['locality_id' => $kashi->id, 'rent' => 600000, 'bedrooms' => 1, 'category_id' => $cat('1-bhk'), 'furnishing' => 'full', 'tenant_pref' => 'bachelor']);
        $b = $this->make(['locality_id' => $kashi->id, 'rent' => 1200000, 'bedrooms' => 3, 'category_id' => $cat('3-bhk'), 'furnishing' => 'unfurnished', 'tenant_pref' => 'family']);
        $c = $this->make(['locality_id' => $bahadur->id, 'rent' => 450000, 'bedrooms' => null, 'category_id' => $cat('boys-pg'), 'gender_pref' => 'male', 'food_available' => true]);
        $d = $this->make(['locality_id' => $bahadur->id, 'rent' => 1500000, 'bedrooms' => 5, 'category_id' => $cat('villa')]);
        Property::factory()->create(['locality_id' => $kashi->id]); // draft — never shown
        $this->make(['locality_id' => $kashi->id, 'expires_at' => now()->subDay()]); // expired by date — never shown

        $id = fn (Property $p) => $p->public_id;

        $this->assertCount(4, $this->ids($this->getJson('/api/v1/properties')));
        $this->assertEqualsCanonicalizing([$id($a), $id($b)], $this->ids($this->getJson('/api/v1/properties?locality[]=kashi-nagar')));
        $this->assertEqualsCanonicalizing([$id($a), $id($c)], $this->ids($this->getJson('/api/v1/properties?max_rent=7000')));
        $this->assertEqualsCanonicalizing([$id($b)], $this->ids($this->getJson('/api/v1/properties?min_rent=10000&max_rent=13000')));
        $this->assertEqualsCanonicalizing([$id($c)], $this->ids($this->getJson('/api/v1/properties?category=pg')));
        $this->assertEqualsCanonicalizing([$id($c)], $this->ids($this->getJson('/api/v1/properties?category=boys-pg&food=1')));
        // Several types at once; a switched-off type (co-living) adds nothing; an unknown type is a 404, not "everything".
        $this->assertEqualsCanonicalizing([$id($a), $id($b), $id($d)], $this->ids($this->getJson('/api/v1/properties?category=home,flat,coliving')));
        $this->assertSame([], $this->ids($this->getJson('/api/v1/properties?category=coliving')));
        $this->assertEqualsCanonicalizing([$id($a), $id($c)], $this->ids($this->getJson('/api/v1/properties?category=1-bhk,pg')));
        $this->getJson('/api/v1/properties?category=home,nope')->assertNotFound();
        $this->assertEqualsCanonicalizing([$id($b), $id($d)], $this->ids($this->getJson('/api/v1/properties?bhk[]=3&bhk[]=4')));
        $this->assertEqualsCanonicalizing([$id($a)], $this->ids($this->getJson('/api/v1/properties?furnishing[]=full')));
        $this->assertNotContains($id($c), $this->ids($this->getJson('/api/v1/properties?gender=female')));
        $this->assertNotContains($id($a), $this->ids($this->getJson('/api/v1/properties?tenant=family')));
    }

    public function test_amenities_must_all_match(): void
    {
        [$wifi, $cctv] = [Amenity::where('slug', 'wi-fi')->first(), Amenity::where('slug', 'cctv')->first()];
        $both = $this->make([]);
        $both->amenities()->attach([$wifi->id, $cctv->id]);
        $one = $this->make([]);
        $one->amenities()->attach([$wifi->id]);

        $this->assertSame([$both->public_id], $this->ids($this->getJson('/api/v1/properties?amenities[]=wi-fi&amenities[]=cctv')));
    }

    public function test_sorting_featured_first_and_rent(): void
    {
        $cheap = $this->make(['rent' => 300000, 'published_at' => now()->subDays(3)]);
        $featured = $this->make(['rent' => 900000, 'is_featured' => true, 'featured_until' => now()->addDays(5), 'published_at' => now()->subDays(5)]);
        $expiredFeature = $this->make(['rent' => 500000, 'is_featured' => true, 'featured_until' => now()->subDay(), 'published_at' => now()->subDays(4)]);
        $newest = $this->make(['rent' => 700000, 'published_at' => now()]);

        $this->assertSame([$featured->public_id, $newest->public_id, $cheap->public_id, $expiredFeature->public_id],
            $this->ids($this->getJson('/api/v1/properties')));
        $this->assertSame([$cheap->public_id, $expiredFeature->public_id, $newest->public_id, $featured->public_id],
            $this->ids($this->getJson('/api/v1/properties?sort=rent_asc')));
        $this->getJson('/api/v1/properties')->assertJsonPath('data.0.badges.featured', true)->assertJsonPath('data.3.badges.featured', false);
    }

    public function test_random_order_is_stable_per_seed_and_pages_do_not_repeat(): void
    {
        Property::factory()->count(12)->active()->create();
        $all = fn ($seed) => [...$this->ids($this->getJson("/api/v1/properties?sort=random&seed=$seed&per_page=6")),
            ...$this->ids($this->getJson("/api/v1/properties?sort=random&seed=$seed&per_page=6&page=2"))];

        $first = $all(11);
        $this->assertCount(12, array_unique($first)); // page 2 continues page 1 — no repeats, none missing
        $this->assertSame($first, $all(11)); // same seed, same order
        $orders = collect([22, 33, 44, 55])->map(fn ($s) => $all($s));
        $this->assertTrue($orders->contains(fn ($o) => $o !== $first)); // other seeds shuffle differently
        $this->getJson('/api/v1/properties?sort=random')->assertOk(); // seed is optional
    }

    public function test_keyword_search_pagination_and_empty_result(): void
    {
        $this->make(['title' => 'Furnished room near railway station']);
        $this->make(['title' => 'Family house with garden and parking']);

        $this->assertCount(1, $this->ids($this->getJson('/api/v1/properties?q=railway')));
        $this->assertCount(1, $this->ids($this->getJson('/api/v1/properties?q=garden')));

        foreach (range(1, 3) as $_) {
            $this->make([]);
        }
        $this->getJson('/api/v1/properties?per_page=2&page=2')->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 5)->assertJsonPath('meta.last_page', 3);

        $this->getJson('/api/v1/properties?q=swimmingpoolpenthouse')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/properties?city=mumbai')->assertNotFound();
        $this->getJson('/api/v1/properties?per_page=500')->assertUnprocessable();
    }

    public function test_map_view_and_bounds(): void
    {
        $in = $this->make(['lat' => 27.9481234, 'lng' => 80.7811234]);
        $this->make(['lat' => 28.5, 'lng' => 80.2]);
        $res = $this->getJson('/api/v1/properties?view=map&bounds=27.9,80.7,28.0,80.9')->assertOk()->assertJsonCount(1, 'data');
        $res->assertJsonPath('data.0.id', $in->public_id)->assertJsonPath('data.0.lat', 27.948);
    }

    public function test_suggest_and_similar(): void
    {
        $this->getJson('/api/v1/search/suggest?q=nagar')->assertOk()->assertJsonPath('data.0.type', 'locality');
        $this->getJson('/api/v1/search/suggest?q=boys')->assertOk()->assertJsonFragment(['label' => 'Boys PG']);
        $this->getJson('/api/v1/search/suggest?q='.urlencode('काशी'))->assertOk()->assertJsonPath('data.0.label', 'Kashi Nagar');

        $p = $this->make([]);
        $other = $this->make([]);
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertOk()->assertJsonCount(1, 'meta.similar');

        // Similar ids are cached, but a listing that goes offline must disappear at once.
        $other->forceFill(['status' => 'paused'])->save();
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertOk()->assertJsonCount(0, 'meta.similar');
    }

    public function test_view_counter_does_not_touch_updated_at(): void
    {
        $p = $this->make([]);
        $before = $p->fresh()->updated_at;
        $this->travel(1)->hours();
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertOk();
        $this->assertSame(1, $p->fresh()->views_count);
        $this->assertEquals($before, $p->fresh()->updated_at);
    }

    public function test_owner_can_preview_own_draft_but_others_cannot(): void
    {
        $draft = Property::factory()->create();
        $this->actingAs($draft->owner)->getJson("/api/v1/properties/{$draft->public_id}")->assertOk()->assertJsonPath('meta.is_public', false);
        $this->assertSame(0, $draft->fresh()->views_count);
    }

    public function test_suspended_owner_listings_hidden_via_denormalised_flag_and_rank_kept_in_sync(): void
    {
        $p = $this->make(['is_featured' => true, 'featured_until' => now()->addDay()]);
        $this->assertSame(2, $p->fresh()->sort_rank);
        $p->owner->forceFill(['status' => 'suspended'])->save();
        $this->assertTrue((bool) $p->fresh()->owner_hidden);
        $this->assertCount(0, $this->ids($this->getJson('/api/v1/properties')));
        $p->owner->forceFill(['status' => 'active'])->save();
        $this->assertCount(1, $this->ids($this->getJson('/api/v1/properties')));

        // Featured period ends → housekeeping drops the rank
        $this->travel(2)->days();
        $this->artisan('billing:housekeeping');
        $this->assertSame(0, $p->fresh()->sort_rank);
    }

    public function test_search_query_count_is_bounded(): void
    {
        foreach (range(1, 10) as $_) {
            $this->make([]);
        }
        \DB::enableQueryLog();
        $this->getJson('/api/v1/properties')->assertOk();
        $this->assertLessThan(15, count(\DB::getQueryLog()), 'Search should eager-load (no N+1).');
    }
}
