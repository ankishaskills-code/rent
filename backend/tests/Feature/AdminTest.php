<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Locality;
use App\Models\Message;
use App\Models\Page;
use App\Models\Property;
use App\Models\Report;
use App\Models\RoommateProfile;
use App\Models\Setting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminTest extends TestCase
{
    private User $admin;
    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        Storage::fake('local');
        $this->admin = User::factory()->withRole('admin')->create();
        $this->super = User::factory()->withRole('super_admin')->create();
    }

    public function test_non_staff_cannot_reach_admin_and_admin_lacks_super_powers(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        foreach (['/api/v1/admin/stats', '/api/v1/admin/users', '/api/v1/admin/reports', '/api/v1/admin/audit-logs'] as $url) {
            $this->actingAs($owner)->getJson($url)->assertForbidden();
        }
        $this->actingAs($this->admin)->getJson('/api/v1/admin/settings')->assertForbidden();
        $this->actingAs($this->admin)->getJson('/api/v1/admin/roles')->assertForbidden();
        $this->actingAs($this->super)->getJson('/api/v1/admin/settings')->assertOk();
    }

    public function test_stats(): void
    {
        Property::factory()->active()->create();
        Property::factory()->create(['status' => 'pending']);
        $this->actingAs($this->admin)->getJson('/api/v1/admin/stats')->assertOk()
            ->assertJsonPath('data.properties.active', 1)->assertJsonPath('data.properties.pending_approval', 1)
            ->assertJsonPath('data.users.owners', 2)->assertJsonStructure(['data' => ['revenue' => ['total'], 'premium_subscriptions', 'reported_listings']]);
    }

    public function test_suspend_user_hides_listings_and_blocks_login(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $p = Property::factory()->active()->create(['user_id' => $owner->id]);
        $token = $owner->createToken('x')->plainTextToken;

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$owner->id}/suspend", ['reason' => 'Fake listings reported'])
            ->assertOk()->assertJsonPath('data.status', 'suspended');
        $this->assertSame(0, $owner->tokens()->count());
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertNotFound();
        $this->withToken($token)->getJson('/api/v1/me')->assertUnauthorized();

        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$owner->id}/unsuspend")->assertJsonPath('data.status', 'active');
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties')->assertJsonCount(1, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.suspended', 'actor_id' => $this->admin->id, 'subject_id' => $owner->id]);
    }

    public function test_user_can_hide_own_profile_without_losing_data(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $p = Property::factory()->active()->create(['user_id' => $owner->id]);

        $this->actingAs($owner)->patchJson('/api/v1/me', ['profile_hidden' => true])->assertOk()->assertJsonPath('data.profile_hidden', true);
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertNotFound();
        // The owner still sees and manages everything; nothing is deleted.
        $this->actingAs($owner)->getJson("/api/v1/properties/{$p->public_id}")->assertOk()->assertJsonPath('meta.is_public', false);
        $this->assertSame('active', $p->fresh()->status);

        // A listing added while hidden stays hidden too.
        $new = Property::factory()->active()->create(['user_id' => $owner->id]);
        $this->assertTrue((bool) $new->fresh()->owner_hidden);

        $this->actingAs($owner)->patchJson('/api/v1/me', ['profile_hidden' => false])->assertJsonPath('data.profile_hidden', false);
        app('auth')->forgetGuards();
        $this->getJson('/api/v1/properties')->assertJsonCount(2, 'data');
    }

    public function test_deletion_requested_owner_listings_are_hidden(): void
    {
        $p = Property::factory()->active()->create();
        $p->owner->forceFill(['status' => 'deletion_requested'])->save();
        $this->getJson('/api/v1/properties')->assertJsonCount(0, 'data');
    }

    public function test_admin_cannot_suspend_staff_or_self(): void
    {
        $other = User::factory()->withRole('admin')->create();
        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$other->id}/suspend", ['reason' => 'testing staff'])->assertForbidden();
        $this->actingAs($this->admin)->postJson("/api/v1/admin/users/{$this->admin->id}/suspend", ['reason' => 'testing self'])->assertForbidden();
        $this->actingAs($this->super)->postJson("/api/v1/admin/users/{$other->id}/suspend", ['reason' => 'super can'])->assertOk();
    }

    public function test_user_search_by_phone(): void
    {
        $u = User::factory()->create(['phone' => '919876500001', 'name' => 'Kamla Devi']);
        $this->actingAs($this->admin)->getJson('/api/v1/admin/users?q=98765 00001')->assertJsonPath('data.0.id', $u->id);
        $this->actingAs($this->admin)->getJson('/api/v1/admin/users?q=Kamla')->assertJsonPath('data.0.id', $u->id);
    }

    public function test_owners_without_listings_filter(): void
    {
        $idle = User::factory()->withRole('owner')->create(['name' => 'Idle Owner']);
        $drafter = User::factory()->withRole('pg_owner')->create(['name' => 'Draft Owner']);
        \App\Models\Property::factory()->for($drafter, 'owner')->create(['status' => 'draft']);
        $listed = User::factory()->withRole('owner')->create();
        \App\Models\Property::factory()->for($listed, 'owner')->create(['status' => 'pending']);
        User::factory()->withRole('tenant')->create();
        User::factory()->withRole('owner')->create(['status' => 'suspended']);

        $r = $this->actingAs($this->admin)->getJson('/api/v1/admin/users?no_listings=1')->assertOk();
        $this->assertEqualsCanonicalizing([$idle->id, $drafter->id], collect($r->json('data'))->pluck('id')->all());
        $this->assertSame(1, collect($r->json('data'))->firstWhere('id', $drafter->id)['drafts_count']);
        $this->assertSame(0, collect($r->json('data'))->firstWhere('id', $drafter->id)['listings_count']);
        $all = collect($this->actingAs($this->admin)->getJson('/api/v1/admin/users')->json('data'));
        $this->assertSame(1, $all->firstWhere('id', $listed->id)['listings_count']);
        $rm = User::factory()->withRole('tenant')->create(['signup_as' => 'roommate']);
        $this->assertTrue(collect($this->actingAs($this->admin)->getJson('/api/v1/admin/users')->json('data'))->firstWhere('id', $rm->id)['roommate']);
        $this->assertTrue($this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$rm->id}")->json('data.roommate'));
        $this->assertFalse($this->actingAs($this->admin)->getJson("/api/v1/admin/users/{$idle->id}")->json('data.roommate'));
    }

    public function test_roles_assignment_rules(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($this->super)->putJson("/api/v1/admin/users/{$u->id}/roles", ['roles' => ['tenant', 'admin']])->assertOk();
        $this->assertTrue($u->fresh()->hasRole('admin'));
        // Last super admin can't be removed
        $this->actingAs(User::factory()->withRole('super_admin')->create())->putJson("/api/v1/admin/users/{$this->super->id}/roles", ['roles' => ['admin']])->assertOk();
        $last = User::role('super_admin')->first();
        $this->actingAs($this->super->fresh())->putJson("/api/v1/admin/users/{$last->id}/roles", ['roles' => ['admin']])->assertForbidden();

        // Roles list works through a real token (sanctum guard) and counts users
        app('auth')->forgetGuards();
        $listed = $this->withToken($last->createToken('t')->plainTextToken)->getJson('/api/v1/admin/roles')->assertOk()->json('data');
        $this->assertGreaterThanOrEqual(1, collect($listed)->firstWhere('name', 'super_admin')['users']);
        $this->withoutToken();
        app('auth')->forgetGuards();

        // Custom moderator role
        $this->actingAs($last)->postJson('/api/v1/admin/roles', ['name' => 'moderator', 'permissions' => ['listings.approve', 'reports.view']])->assertCreated();
        $mod = User::factory()->create();
        $mod->assignRole('moderator');
        $this->actingAs($mod)->getJson('/api/v1/admin/listings')->assertOk();
        $this->actingAs($mod)->getJson('/api/v1/admin/users')->assertForbidden();
        $this->actingAs($last)->putJson('/api/v1/admin/roles/'.Role::where('name', 'super_admin')->value('id'), ['permissions' => []])->assertUnprocessable();
    }

    public function test_purge_command_anonymises_after_grace_period(): void
    {
        $u = User::factory()->withRole('owner')->create(['name' => 'Gone User', 'email' => 'gone@example.com']);
        $p = Property::factory()->active()->create(['user_id' => $u->id]);
        $u->forceFill(['status' => 'deletion_requested', 'deletion_requested_at' => now()->subDays(31)])->save();

        $this->artisan('users:purge-deleted')->assertSuccessful();
        $row = User::withTrashed()->find($u->id);
        $this->assertNull($row->name);
        $this->assertNull($row->email);
        $this->assertSame('del'.$u->id, $row->phone);
        $this->assertSoftDeleted($row);
        $this->assertSoftDeleted($p);
        $this->assertNull(Property::withTrashed()->find($p->id)->address);
        // The phone number can register again
        $this->postJson('/api/v1/auth/otp/send', ['phone' => substr($u->getOriginal('phone'), 2)])->assertOk();
    }

    public function test_listing_suspend_unsuspend_feature_remove(): void
    {
        $p = Property::factory()->active()->create();
        $base = "/api/v1/admin/listings/{$p->public_id}";

        $this->actingAs($this->admin)->postJson("{$base}/feature", ['days' => 7])->assertOk()->assertJsonPath('data.is_featured', true);
        $this->actingAs($this->admin)->postJson("{$base}/suspend", ['reason' => 'Misleading photos'])->assertJsonPath('data.status', 'suspended');
        $this->actingAs($p->owner)->patchJson("/api/v1/owner/properties/{$p->public_id}", ['title' => 'Trying to edit suspended'])->assertForbidden();
        $this->actingAs($this->admin)->postJson("{$base}/unsuspend")->assertJsonPath('data.status', 'pending');
        $this->actingAs($this->admin)->getJson($base)->assertOk()->assertJsonPath('data.owner.phone', $p->owner->phone);
        $this->actingAs($this->admin)->deleteJson($base, ['reason' => 'Owner request'])->assertOk();
        $this->assertSoftDeleted($p);
        $this->assertSame(4, AuditLog::where('subject_id', $p->id)->where('action', 'like', 'listing.%')->count());
    }

    public function test_listing_filters_duplicates_and_reported(): void
    {
        $orig = Property::factory()->active()->create();
        $dupe = Property::factory()->create(['status' => 'pending', 'duplicate_of_id' => $orig->id]);
        $reported = Property::factory()->active()->create();
        Report::create(['reporter_id' => $this->admin->id, 'reportable_type' => $reported->getMorphClass(), 'reportable_id' => $reported->id, 'reason' => 'fake']);

        $this->actingAs($this->admin)->getJson('/api/v1/admin/listings?flag=duplicate')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $dupe->public_id);
        $this->actingAs($this->admin)->getJson('/api/v1/admin/listings?flag=reported')->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $reported->public_id);
    }

    public function test_locality_approval_and_merge(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $suggested = Locality::create(['city_id' => 1, 'name' => 'Kashinagar', 'slug' => 'kashinagar', 'is_active' => false, 'source' => 'user', 'created_by' => $owner->id]);
        $p = Property::factory()->create(['user_id' => $owner->id, 'locality_id' => $suggested->id]);
        $good = Locality::create(['city_id' => 1, 'name' => 'Shiv Colony', 'slug' => 'shiv-colony', 'is_active' => false, 'source' => 'user', 'created_by' => $owner->id]);

        $this->actingAs($this->admin)->getJson('/api/v1/admin/localities?status=pending')->assertJsonCount(2, 'data.data');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/localities/{$good->id}/approve")->assertJsonPath('data.is_active', true);
        $kashi = Locality::where('slug', 'kashi-nagar')->first();
        $this->actingAs($this->admin)->postJson("/api/v1/admin/localities/{$suggested->id}/merge", ['into_id' => $kashi->id])->assertOk();
        $this->assertSame($kashi->id, $p->fresh()->locality_id);
        $this->assertDatabaseMissing('localities', ['id' => $suggested->id]);
        // A roommate who preferred the misspelt locality now prefers the merged one
        $this->assertContains('Shiv Colony', array_column($this->getJson('/api/v1/cities/lakhimpur-kheri/localities')->json('data'), 'name'));
    }

    public function test_verification_document_is_encrypted_private_and_logged(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $owner->ownerProfile()->create(['type' => 'owner']);
        $pdf = UploadedFile::fake()->createWithContent('aadhaar.pdf', '%PDF-1.4 SECRET-ID-CONTENT');

        $id = $this->actingAs($owner)->postJson('/api/v1/owner/verifications', ['type' => 'identity', 'document_type' => 'aadhaar', 'document_last4' => '1234', 'file' => $pdf])
            ->assertCreated()->json('data.id');
        $v = Verification::find($id);
        $raw = Storage::disk('local')->get($v->document_path);
        $this->assertStringNotContainsString('SECRET-ID-CONTENT', $raw); // encrypted at rest
        $this->assertSame([], Storage::disk('public')->allFiles());       // never on the public disk
        $this->assertSame('pending', $owner->ownerProfile->fresh()->verification_status);

        // Duplicate pending submission blocked
        $this->actingAs($owner)->postJson('/api/v1/owner/verifications', ['type' => 'identity', 'document_type' => 'pan', 'file' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')])->assertStatus(409);

        // A custom role without view_documents can list but not open documents
        Role::create(['name' => 'verifier_lite', 'guard_name' => 'web'])->givePermissionTo(['dashboard.view', 'verifications.view']);
        $lite = User::factory()->create();
        $lite->assignRole('verifier_lite');
        $this->actingAs($lite)->getJson('/api/v1/admin/verifications')->assertOk()->assertJsonPath('data.0.document_last4', '1234');
        $this->actingAs($lite)->get("/api/v1/admin/verifications/{$id}/document")->assertForbidden();

        $res = $this->actingAs($this->admin)->get("/api/v1/admin/verifications/{$id}/document")->assertOk()->assertHeader('Cache-Control', 'no-store, private');
        $this->assertStringContainsString('SECRET-ID-CONTENT', $res->getContent());
        $this->assertDatabaseHas('audit_logs', ['action' => 'verification.document_viewed', 'actor_id' => $this->admin->id]);

        $this->actingAs($this->admin)->postJson("/api/v1/admin/verifications/{$id}/decide", ['decision' => 'verified'])->assertJsonPath('data.status', 'verified');
        $this->assertSame('verified', $owner->ownerProfile->fresh()->verification_status);
        $p = Property::factory()->active()->create(['user_id' => $owner->id]);
        $this->getJson("/api/v1/properties/{$p->public_id}")->assertJsonPath('data.badges.verified_owner', true);

        // Expiry drops the badge
        $this->travel(366)->days();
        $this->artisan('verifications:expire')->assertSuccessful();
        $this->assertSame('expired', $owner->ownerProfile->fresh()->verification_status);
    }

    public function test_verification_reject_requires_reason(): void
    {
        $owner = User::factory()->withRole('owner')->create();
        $id = $this->actingAs($owner)->postJson('/api/v1/owner/verifications', ['type' => 'identity', 'document_type' => 'pan',
            'file' => UploadedFile::fake()->create('p.pdf', 10, 'application/pdf')])->json('data.id');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/verifications/{$id}/decide", ['decision' => 'rejected'])->assertJsonValidationErrors('reason');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/verifications/{$id}/decide", ['decision' => 'rejected', 'reason' => 'Blurry'])->assertOk();
        $this->actingAs($owner)->getJson('/api/v1/owner/verifications')->assertJsonPath('data.0.rejection_reason', 'Blurry');
    }

    public function test_report_resolution_with_actions(): void
    {
        $p = Property::factory()->active()->create();
        $r1 = Report::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => $p->getMorphClass(), 'reportable_id' => $p->id, 'reason' => 'fake']);
        Report::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => $p->getMorphClass(), 'reportable_id' => $p->id, 'reason' => 'fraud']);

        $this->actingAs($this->admin)->getJson("/api/v1/admin/reports/{$r1->id}")->assertJsonPath('data.reports_on_same_target', 2)
            ->assertJsonPath('data.target.title', $p->title);
        $this->actingAs($this->admin)->postJson("/api/v1/admin/reports/{$r1->id}/resolve", ['status' => 'resolved', 'resolution' => 'Confirmed fake', 'action' => 'suspend_listing'])->assertOk();
        $this->assertSame('suspended', $p->fresh()->status);
        $this->assertSame(0, Report::where('status', 'open')->count()); // both closed together
        $this->actingAs($this->admin)->postJson("/api/v1/admin/reports/{$r1->id}/resolve", ['status' => 'dismissed', 'resolution' => 'again'])->assertStatus(409);
    }

    public function test_report_on_message_suspends_sender_and_roommate_moderation(): void
    {
        $sender = User::factory()->withRole('owner')->create();
        $m = \App\Models\Conversation::create(['context_type' => 'enquiry', 'context_id' => 1])->messages()->create(['sender_id' => $sender->id, 'body' => 'Pay advance on this UPI']);
        $r = Report::create(['reporter_id' => User::factory()->create()->id, 'reportable_type' => $m->getMorphClass(), 'reportable_id' => $m->id, 'reason' => 'fraud']);
        $this->actingAs($this->admin)->getJson("/api/v1/admin/reports/{$r->id}")->assertJsonPath('data.target.body', 'Pay advance on this UPI');
        $this->actingAs($this->admin)->postJson("/api/v1/admin/reports/{$r->id}/resolve", ['status' => 'resolved', 'resolution' => 'Advance-fee scam', 'action' => 'suspend_user'])->assertOk();
        $this->assertSame('suspended', $sender->fresh()->status);

        $u = User::factory()->create();
        $rp = new RoommateProfile(['display_name' => 'X', 'age' => 25, 'gender' => 'male', 'looking_for_gender' => 'any', 'occupation_type' => 'working',
            'city_id' => 1, 'budget_min' => 300000, 'budget_max' => 400000, 'move_in_date' => now()->addDays(5), 'sharing_pref' => 'any']);
        $rp->user_id = $u->id;
        $rp->save();
        $this->actingAs($this->admin)->postJson("/api/v1/admin/roommates/{$rp->id}/status", ['status' => 'suspended', 'reason' => 'Inappropriate intro'])->assertOk();
        $this->assertSame(0, RoommateProfile::discoverable()->count());
    }

    public function test_cms_page_is_sanitized_and_public(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/pages', ['slug' => 'house-rules', 'title' => 'House rules',
            'body' => '<h2>Before you pay</h2><p onmouseover="steal()">Visit first.<script>alert(1)</script></p><a href="javascript:x">x</a>'])->assertCreated();
        $page = Page::where('slug', 'house-rules')->first();
        $body = $page->body;
        $this->assertStringNotContainsString('script', $body);
        $this->assertStringNotContainsString('onmouseover', $body);
        $this->assertStringNotContainsString('javascript:', $body);
        $this->getJson('/api/v1/pages/house-rules')->assertOk()->assertJsonPath('data.title', 'House rules');
        $this->actingAs($this->admin)->getJson('/api/v1/admin/pages/'.$page->id)->assertOk()->assertJsonPath('data.slug', 'house-rules');
        $this->getJson('/api/v1/pages/missing')->assertNotFound();
    }

    public function test_banner_and_seo(): void
    {
        $this->actingAs($this->admin)->postJson('/api/v1/admin/banners', ['title' => 'List free', 'image' => UploadedFile::fake()->image('b.jpg', 1200, 400),
            'link_url' => 'javascript:alert(1)'])->assertJsonValidationErrors('link_url');
        $this->actingAs($this->admin)->postJson('/api/v1/admin/banners', ['title' => 'List free', 'image' => UploadedFile::fake()->image('b.jpg', 1200, 400),
            'link_url' => '/post-property'])->assertCreated();
        $this->getJson('/api/v1/banners?placement=home')->assertJsonCount(1, 'data');

        $this->actingAs($this->admin)->putJson('/api/v1/admin/seo', ['path' => '/lakhimpur-kheri/pg-for-boys', 'title' => 'Boys PG in Lakhimpur Kheri'])->assertOk();
        $this->getJson('/api/v1/seo?path=/lakhimpur-kheri/pg-for-boys')->assertJsonPath('data.title', 'Boys PG in Lakhimpur Kheri');
    }

    public function test_settings_are_type_checked_and_plans_editable(): void
    {
        $this->actingAs($this->super)->patchJson('/api/v1/admin/settings', ['settings' => ['listing_validity_days' => 'abc']])->assertUnprocessable();
        $this->actingAs($this->super)->patchJson('/api/v1/admin/settings', ['settings' => ['not_a_key' => 1]])->assertUnprocessable();
        $this->actingAs($this->super)->patchJson('/api/v1/admin/settings', ['settings' => ['listing_validity_days' => 45, 'support_phone' => '+91 99999 00000']])->assertOk();
        $this->assertSame(45, Setting::get('listing_validity_days'));

        $plan = SubscriptionPlan::where('code', 'premium_listing')->first();
        $this->actingAs($this->admin)->patchJson("/api/v1/admin/plans/{$plan->id}", ['price' => 14900])->assertOk();
        $this->getJson('/api/v1/plans')->assertJsonPath('data.1.price', 14900);
        $free = SubscriptionPlan::where('code', 'free')->first();
        $this->actingAs($this->admin)->patchJson("/api/v1/admin/plans/{$free->id}", ['price' => 100])->assertUnprocessable();
    }

    public function test_category_and_amenity_management(): void
    {
        $pg = \App\Models\PropertyCategory::where('slug', 'pg')->first();
        $this->actingAs($this->admin)->postJson('/api/v1/admin/categories', ['parent_id' => $pg->id, 'name' => 'Senior Citizen PG'])->assertCreated()
            ->assertJsonPath('data.group', 'pg');
        $this->assertCount(6, collect($this->getJson('/api/v1/categories')->json('data'))->firstWhere('slug', 'pg')['children']);
        $this->actingAs($this->admin)->postJson('/api/v1/admin/amenities', ['name' => 'Solar Water Heater', 'group' => 'building'])->assertCreated();
        $this->actingAs($this->admin)->postJson('/api/v1/admin/amenities', ['name' => 'Solar Water Heater', 'group' => 'building'])->assertUnprocessable();
    }

    public function test_broadcast_and_audit_log(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $owner = User::factory()->withRole('owner')->create();
        $this->actingAs($this->admin)->postJson('/api/v1/admin/broadcasts', ['title' => 'Diwali offer', 'body' => 'Featured listing at ₹299', 'audience' => 'owners'])->assertStatus(202);
        $this->assertSame(1, $owner->notifications()->count());
        $this->assertSame(0, $tenant->notifications()->count());

        $this->actingAs($this->admin)->getJson('/api/v1/admin/audit-logs?action=broadcast.sent')->assertJsonPath('meta.total', 1);
    }

    public function test_enquiry_admin_list_excludes_chat_content(): void
    {
        $tenant = User::factory()->withRole('tenant')->create();
        $p = Property::factory()->active()->create();
        $this->actingAs($tenant)->postJson("/api/v1/properties/{$p->public_id}/enquiries", ['message' => 'PRIVATE MESSAGE TEXT here']);
        $json = $this->actingAs($this->admin)->getJson('/api/v1/admin/enquiries')->assertOk()->assertJsonCount(1, 'data')->getContent();
        $this->assertStringNotContainsString('PRIVATE MESSAGE TEXT', $json);
    }
}
