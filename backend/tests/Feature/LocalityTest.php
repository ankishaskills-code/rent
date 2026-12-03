<?php

namespace Tests\Feature;

use App\Models\Locality;
use App\Models\User;
use Tests\TestCase;

class LocalityTest extends TestCase
{
    private const URL = '/api/v1/cities/lakhimpur-kheri/localities';

    public function test_seeded_mohallas_are_listed_and_searchable(): void
    {
        $names = array_column($this->getJson(self::URL)->assertOk()->json('data'), 'name');
        foreach (['Kashi Nagar', 'Bahadur Nagar', 'Bajpai Colony'] as $n) {
            $this->assertContains($n, $names);
        }
        $this->getJson(self::URL.'?q=nagar')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson(self::URL.'?q='.urlencode('काशी'))->assertOk()->assertJsonPath('data.0.name', 'Kashi Nagar');
    }

    public function test_owner_can_suggest_new_locality_which_stays_hidden_until_approved(): void
    {
        $owner = User::factory()->withRole('owner')->create();

        $this->actingAs($owner)->postJson(self::URL, ['name' => '  shiv   colony '])
            ->assertCreated()->assertJsonPath('data.name', 'Shiv Colony')
            ->assertJsonPath('data.status', 'pending_approval')->assertJsonPath('created', true);

        $this->assertDatabaseHas('localities', ['slug' => 'shiv-colony', 'is_active' => false, 'source' => 'user', 'created_by' => $owner->id]);
        $this->assertNotContains('Shiv Colony', array_column($this->getJson(self::URL)->json('data'), 'name'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'locality.suggested']);

        // Approving makes it public.
        Locality::where('slug', 'shiv-colony')->update(['is_active' => true, 'approved_at' => now()]);
        \Illuminate\Support\Facades\Cache::flush();
        $this->assertContains('Shiv Colony', array_column($this->getJson(self::URL)->json('data'), 'name'));
    }

    public function test_duplicate_name_returns_existing_locality(): void
    {
        $owner = User::factory()->withRole('pg_owner')->create();
        $this->actingAs($owner)->postJson(self::URL, ['name' => 'KASHI NAGAR'])
            ->assertOk()->assertJsonPath('created', false)->assertJsonPath('data.status', 'approved');
        $this->assertSame(1, Locality::where('slug', 'kashi-nagar')->count());
    }

    public function test_tenants_and_guests_cannot_add_localities(): void
    {
        $this->postJson(self::URL, ['name' => 'New Area'])->assertUnauthorized();
        $tenant = User::factory()->withRole('tenant')->create();
        $this->actingAs($tenant)->postJson(self::URL, ['name' => 'New Area'])->assertForbidden();
    }

    public function test_validation_and_daily_limit(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($owner)->postJson(self::URL, ['name' => '<script>x</script>'])->assertJsonValidationErrors('name');
        $this->actingAs($owner)->postJson(self::URL, ['name' => 'ab'])->assertJsonValidationErrors('name');

        foreach (['Area One', 'Area Two', 'Area Three', 'Area Four', 'Area Five'] as $n) {
            $this->actingAs($owner)->postJson(self::URL, ['name' => $n])->assertCreated();
        }
        $this->actingAs($owner)->postJson(self::URL, ['name' => 'Area Six'])->assertStatus(429);
    }
}
