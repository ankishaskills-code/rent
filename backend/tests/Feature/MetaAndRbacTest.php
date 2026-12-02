<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class MetaAndRbacTest extends TestCase
{
    public function test_reference_endpoints_return_seeded_data(): void
    {
        $this->getJson('/api/v1/cities')->assertOk()->assertJsonPath('data.0.slug', 'lakhimpur-kheri')->assertJsonPath('data.0.is_launched', true);
        $this->getJson('/api/v1/cities/lakhimpur-kheri/localities')->assertOk()->assertJsonCount(12, 'data')->assertJsonPath('data.0.is_popular', true);
        $this->getJson('/api/v1/cities/nowhere/localities')->assertNotFound();
        $cats = $this->getJson('/api/v1/categories')->assertOk()->json('data');
        $this->assertSame(['home', 'flat', 'room', 'pg', 'hostel', 'coliving', 'roommate'], array_column($cats, 'slug'));
        $this->assertCount(5, $cats[3]['children']); // PG subcategories
        $this->getJson('/api/v1/amenities')->assertOk();
        $this->getJson('/api/v1/plans')->assertOk()->assertJsonPath('data.1.price', 19900);
        $this->getJson('/api/v1/config')->assertOk()->assertJsonPath('data.currency', 'INR')
            ->assertJsonMissingPath('data.settings.seller_gstin'); // private settings not exposed
    }

    public function test_role_permissions(): void
    {
        $admin = User::factory()->withRole('admin')->create();
        $super = User::factory()->withRole('super_admin')->create();
        $owner = User::factory()->withRole('owner')->create();

        $this->assertTrue($admin->can('listings.approve'));
        $this->assertFalse($admin->can('roles.manage'));
        $this->assertFalse($admin->can('payments.refund'));
        $this->assertTrue($super->can('roles.manage'));
        $this->assertFalse($owner->can('listings.approve'));
        $this->assertTrue($admin->isAdmin());
        $this->assertFalse($owner->isAdmin());
    }

    public function test_me_exposes_permissions_only_to_admins(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($owner)->getJson('/api/v1/me')->assertJsonMissingPath('data.permissions');
        $admin = User::factory()->withRole('admin')->create();
        $this->actingAs($admin)->getJson('/api/v1/me')->assertJsonPath('data.permissions.0', 'dashboard.view');
    }
}
