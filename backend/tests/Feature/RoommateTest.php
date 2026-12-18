<?php

namespace Tests\Feature;

use App\Models\Conversation;
use App\Models\Locality;
use App\Models\RoommateProfile;
use App\Models\User;
use App\Services\Roommates\CompatibilityScorer;
use Tests\TestCase;

class RoommateTest extends TestCase
{
    private function loc(string $slug): int
    {
        return Locality::where('slug', $slug)->value('id');
    }

    private function profilePayload(array $over = []): array
    {
        $base = [
            'display_name' => 'Aman', 'age' => 24, 'gender' => 'male', 'looking_for_gender' => 'male',
            'occupation' => 'Bank clerk', 'occupation_type' => 'working', 'city_id' => 1,
            'budget_min' => 300000, 'budget_max' => 500000, 'move_in_date' => now()->addDays(20)->toDateString(),
            'sharing_pref' => 'shared', 'intro' => 'Quiet, tidy, work 9-6.',
            'locality_ids' => [$this->loc('kashi-nagar'), $this->loc('bahadur-nagar')],
            'lifestyle' => ['food' => 'veg', 'smoking' => 'no', 'drinking' => 'no', 'sleep_schedule' => 'early', 'cleanliness' => 4, 'guests' => 'rarely'],
        ];
        // Lists replace wholesale; only the lifestyle object is merged key-by-key.
        $lifestyle = array_merge($base['lifestyle'], $over['lifestyle'] ?? []);

        return array_merge($base, $over, ['lifestyle' => $lifestyle]);
    }

    private function userWithProfile(array $over = [], string $name = 'Aman Verma'): User
    {
        $u = User::factory()->withRole('tenant')->create(['name' => $name]);
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload($over))->assertSuccessful();

        return $u;
    }

    public function test_create_and_update_profile(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($u)->getJson('/api/v1/roommate/profile')->assertJsonPath('data', null);
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload())->assertCreated()
            ->assertJsonPath('data.age', 24)->assertJsonPath('data.age_band', '22–25')
            ->assertJsonPath('data.lifestyle.food', 'veg')->assertJsonCount(2, 'data.localities');
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload(['budget_max' => 600000, 'locality_ids' => []]))
            ->assertOk()->assertJsonPath('data.budget_max', 600000)->assertJsonCount(0, 'data.localities');
        $this->assertSame(1, RoommateProfile::count());
    }

    public function test_profile_validation(): void
    {
        $u = User::factory()->create();
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload([
            'age' => 16, 'budget_min' => 500000, 'budget_max' => 300000, 'move_in_date' => now()->subDay()->toDateString(),
            'lifestyle' => ['cleanliness' => 9],
        ]))->assertJsonValidationErrors(['age', 'budget_max', 'move_in_date', 'lifestyle.cleanliness']);

        // Linking someone else's listing is refused
        $p = \App\Models\Property::factory()->create();
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload(['property_id' => $p->public_id]))->assertUnprocessable();
    }

    public function test_scorer_rewards_overlap_and_explains(): void
    {
        $a = $this->userWithProfile()->roommateProfile()->with('preferences', 'localities')->first();
        $twin = $this->userWithProfile([], 'Rohit Kumar')->roommateProfile()->with('preferences', 'localities')->first();
        $opposite = $this->userWithProfile([
            'budget_min' => 1200000, 'budget_max' => 1500000, 'move_in_date' => now()->addDays(85)->toDateString(),
            'sharing_pref' => 'private', 'locality_ids' => [$this->loc('gola-gokarannath')],
            'lifestyle' => ['food' => 'nonveg', 'smoking' => 'yes', 'sleep_schedule' => 'late', 'cleanliness' => 1, 'guests' => 'often'],
        ], 'Vikas Yadav')->roommateProfile()->with('preferences', 'localities')->first();

        $scorer = app(CompatibilityScorer::class);
        $good = $scorer->score($a, $twin);
        $bad = $scorer->score($a, $opposite);

        $this->assertSame(100, $good['score']);
        $this->assertContains('Both vegetarian', $good['reasons']);
        $this->assertContains('Both non-smokers', $good['reasons']);
        $this->assertSame(0, $bad['score']);
        $this->assertContains('Budgets are far apart', $bad['cautions']);
        $this->assertContains('Different sleep schedules', $bad['cautions']);
        $this->assertSame(['budget', 'locality', 'move_in', 'sharing', 'lifestyle'], array_keys($good['breakdown']));
    }

    public function test_matches_are_ranked_filtered_and_private(): void
    {
        $me = $this->userWithProfile();
        $best = $this->userWithProfile([], 'Rohit Kumar');
        $ok = $this->userWithProfile(['lifestyle' => ['food' => 'nonveg', 'sleep_schedule' => 'late']], 'Sahil Khan');
        $this->userWithProfile(['gender' => 'female', 'looking_for_gender' => 'female'], 'Neha Singh');          // gender mismatch
        $this->userWithProfile(['looking_for_gender' => 'female'], 'Raj Mehta');                                  // he wants female only
        $this->userWithProfile(['budget_min' => 2000000, 'budget_max' => 3000000], 'Rich Kid');                   // budget way off
        $hidden = $this->userWithProfile(['is_visible' => false], 'Hidden Person');

        $res = $this->actingAs($me)->getJson('/api/v1/roommate/matches')->assertOk();
        $names = array_column($res->json('data'), 'display_name');
        $this->assertSame(2, $res->json('meta.total'));
        $this->assertSame([$best->roommateProfile->id, $ok->roommateProfile->id], array_column($res->json('data'), 'id'));
        $this->assertGreaterThan($res->json('data.1.match.score'), $res->json('data.0.match.score'));
        $this->assertNotNull($res->json('meta.disclaimer'));

        // Privacy: no exact age/move-in date, no phones
        $res->assertJsonPath('data.0.age', null)->assertJsonPath('data.0.move_in_date', null);
        $this->assertStringNotContainsString($best->phone, $res->getContent());

        // min_score filter
        $this->assertSame(1, $this->actingAs($me)->getJson('/api/v1/roommate/matches?min_score=95')->json('meta.total'));

        // Blocked users disappear
        $this->actingAs($me)->postJson('/api/v1/blocks', ['user_id' => $best->id]);
        $this->assertSame(1, $this->actingAs($me)->getJson('/api/v1/roommate/matches')->json('meta.total'));
        $this->actingAs($me)->getJson('/api/v1/roommate/profiles/'.$best->roommateProfile->id)->assertNotFound();
        $this->actingAs($me)->getJson('/api/v1/roommate/profiles/'.$hidden->roommateProfile->id)->assertNotFound();
    }

    public function test_matches_require_profile(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/roommate/matches')->assertStatus(409);
    }

    public function test_validation_messages_are_in_plain_rupees(): void
    {
        $u = User::factory()->withRole('tenant')->create();
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload(['budget_min' => 30000, 'budget_max' => 20000, 'age' => 12]))
            ->assertStatus(422)
            ->assertJsonPath('errors.budget_min.0', 'Budget from must be between ₹500 and ₹1,00,000.')
            ->assertJsonPath('errors.budget_max.0', 'Budget up to must be between ₹500 and ₹1,00,000.')
            ->assertJsonPath('errors.age.0', 'Enter your age (18 to 80).');
        $this->actingAs($u)->putJson('/api/v1/roommate/profile', $this->profilePayload(['budget_min' => 500000, 'budget_max' => 300000]))
            ->assertJsonPath('errors.budget_max.0', '"Budget up to" must be the same as or more than "Budget from".');
    }

    public function test_owners_cannot_use_roommate_matching_to_skip_the_listing_unlock(): void
    {
        $seeker = $this->userWithProfile();
        $owner = User::factory()->withRole('owner')->create();
        foreach (['pg_owner', 'agent'] as $role) {
            $this->actingAs(User::factory()->withRole($role)->create())->putJson('/api/v1/roommate/profile', $this->profilePayload())->assertForbidden();
        }

        // An owner can't make a profile, see matches or send requests; the app is told why.
        $this->actingAs($owner)->getJson('/api/v1/roommate/profile')->assertJsonPath('meta.allowed', false);
        $this->actingAs($owner)->putJson('/api/v1/roommate/profile', $this->profilePayload())->assertForbidden();
        $this->actingAs($owner)->getJson('/api/v1/roommate/matches')->assertForbidden();
        $this->actingAs($owner)->postJson('/api/v1/roommate/connections', ['profile_id' => $seeker->roommateProfile->id])->assertForbidden();
        $this->actingAs($seeker)->getJson('/api/v1/roommate/profile')->assertJsonPath('meta.allowed', true);

        // A roommate who later adds an owner role disappears from matches and can't be connected to.
        $other = $this->userWithProfile([], 'Rohit Kumar');
        $this->actingAs($seeker)->getJson('/api/v1/roommate/matches')->assertJsonCount(1, 'data');
        $this->actingAs($other)->postJson('/api/v1/me/roles', ['role' => 'owner'])->assertOk();
        $this->actingAs($seeker)->getJson('/api/v1/roommate/matches')->assertJsonCount(0, 'data');
        $this->actingAs($seeker)->postJson('/api/v1/roommate/connections', ['profile_id' => $other->roommateProfile->id])->assertNotFound();

        // ...and if they were already connected, the numbers are hidden and phone numbers in that chat are masked.
        $third = $this->userWithProfile([], 'Vikas Gupta');
        $connId = $this->actingAs($seeker)->postJson('/api/v1/roommate/connections', ['profile_id' => $third->roommateProfile->id])->json('data.id');
        $convId = $this->actingAs($third)->patchJson("/api/v1/roommate/connections/{$connId}", ['action' => 'accept'])->json('data.conversation_id');
        $this->actingAs($seeker)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.phone', '+'.$third->phone);
        $this->actingAs($third)->postJson('/api/v1/me/roles', ['role' => 'owner'])->assertOk();
        $this->actingAs($seeker)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.phone', null);
        $this->assertFalse(app(\App\Services\Engagement\ContactAccess::class)->conversationOpen(Conversation::find($convId)));
    }

    public function test_connection_request_accept_opens_chat(): void
    {
        $a = $this->userWithProfile();
        $b = $this->userWithProfile([], 'Rohit Kumar');
        $bProfile = $b->roommateProfile->id;

        $connId = $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $bProfile, 'message' => 'Hi! Looking near Kashi Nagar too.'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->assertJsonPath('data.conversation_id', null)->json('data.id');
        $this->assertSame('connection_request', $b->notifications()->first()->data['event']);

        // No chat before consent
        $this->assertSame(0, Conversation::count());
        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $bProfile])->assertStatus(409);
        $this->actingAs($a)->getJson('/api/v1/roommate/profiles/'.$bProfile)->assertJsonPath('data.connection.status', 'pending_sent');

        // Sender can't accept own request
        $this->actingAs($a)->patchJson("/api/v1/roommate/connections/{$connId}", ['action' => 'accept'])->assertForbidden();

        // Numbers stay private until the request is accepted
        $this->actingAs($b)->getJson('/api/v1/roommate/connections?type=received')->assertJsonCount(1, 'data')->assertJsonPath('data.0.with.phone', null);
        $this->actingAs($a)->getJson('/api/v1/roommate/connections?type=sent')->assertJsonPath('data.0.with.phone', null);
        $this->assertStringNotContainsString($b->phone, $this->actingAs($a)->getJson('/api/v1/roommate/profiles/'.$bProfile)->getContent());
        $convId = $this->actingAs($b)->patchJson("/api/v1/roommate/connections/{$connId}", ['action' => 'accept'])
            ->assertOk()->assertJsonPath('data.status', 'accepted')->json('data.conversation_id');
        $this->assertNotNull($convId);
        $this->assertSame('connection_accepted', $a->notifications()->latest()->first()->data['event']);

        // After accepting, both see each other's number
        $this->actingAs($a)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.phone', '+'.$b->phone)
            ->assertJsonPath('data.0.with.whatsapp_url', 'https://wa.me/'.$b->phone);
        $this->actingAs($b)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.phone', '+'.$a->phone);

        // A block hides the numbers again
        \App\Models\Block::create(['blocker_id' => $b->id, 'blocked_id' => $a->id]);
        $this->actingAs($a)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.phone', null);
        \App\Models\Block::query()->delete();

        $this->actingAs($a)->postJson("/api/v1/conversations/{$convId}/messages", ['body' => 'Great, shall we meet Sunday?'])->assertCreated();
        $this->actingAs($b)->getJson('/api/v1/dashboard')->assertJsonPath('data.unread_messages', 1);
    }

    public function test_reverse_request_auto_accepts_and_reject_cooldown(): void
    {
        $a = $this->userWithProfile();
        $b = $this->userWithProfile([], 'Rohit Kumar');
        $c = $this->userWithProfile([], 'Sahil Khan');

        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $b->roommateProfile->id]);
        $this->actingAs($b)->postJson('/api/v1/roommate/connections', ['profile_id' => $a->roommateProfile->id])
            ->assertOk()->assertJsonPath('data.status', 'accepted');

        $id = $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $c->roommateProfile->id])->json('data.id');
        $this->actingAs($c)->patchJson("/api/v1/roommate/connections/{$id}", ['action' => 'reject'])->assertJsonPath('data.status', 'rejected');
        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $c->roommateProfile->id])->assertStatus(409);
        $this->travel(31)->days();
        $this->actingAs($a)->putJson('/api/v1/roommate/profile', $this->profilePayload(['move_in_date' => now()->addDays(5)->toDateString()]));
        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $c->roommateProfile->id])->assertCreated();
    }

    public function test_cannot_respond_to_others_connections(): void
    {
        $a = $this->userWithProfile();
        $b = $this->userWithProfile([], 'Rohit Kumar');
        $id = $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $b->roommateProfile->id])->json('data.id');
        $this->actingAs(User::factory()->create())->patchJson("/api/v1/roommate/connections/{$id}", ['action' => 'accept'])->assertNotFound();
    }

    public function test_delete_profile_hides_from_matches(): void
    {
        $me = $this->userWithProfile();
        $other = $this->userWithProfile([], 'Rohit Kumar');
        $this->actingAs($other)->deleteJson('/api/v1/roommate/profile')->assertOk();
        $this->assertSame(0, $this->actingAs($me)->getJson('/api/v1/roommate/matches')->json('meta.total'));
    }

    public function test_hidden_profile_leaves_matches_and_comes_back(): void
    {
        $me = $this->userWithProfile();
        $other = $this->userWithProfile([], 'Rohit Kumar');
        $this->assertSame(1, $this->actingAs($me)->getJson('/api/v1/roommate/matches')->json('meta.total'));

        $this->actingAs($other)->patchJson('/api/v1/me', ['profile_hidden' => true])->assertOk()->assertJsonPath('data.profile_hidden', true);
        app('auth')->forgetGuards();
        $this->assertSame(0, $this->actingAs($me)->getJson('/api/v1/roommate/matches')->json('meta.total'));
        $this->assertNotNull($other->fresh()->roommateProfile, 'nothing is deleted');

        $other->fresh()->forceFill(['profile_hidden' => false])->save();
        $this->assertSame(1, $this->actingAs($me)->getJson('/api/v1/roommate/matches')->json('meta.total'));
    }

    public function test_background_move_in_choice_and_village_privacy(): void
    {
        $bg = ['move_in_when' => 'next_month', 'move_in_date' => null, 'qualification' => 'graduate', 'qualification_subject' => 'BSc Maths',
            'activities' => ['preparing'], 'exams' => ['ssc', 'up_police'], 'coaching' => 'Gyan Coaching',
            'home_state' => 'Uttar Pradesh', 'home_district' => 'Sitapur', 'home_village' => 'Mahmudabad',
            'lifestyle' => ['study_hours' => 'night', 'languages' => ['hindi', 'awadhi']]];
        $payload = fn (array $o = []) => array_filter($this->profilePayload($o + $bg), fn ($v) => $v !== null);
        $a = User::factory()->withRole('tenant')->create();
        $this->actingAs($a)->putJson('/api/v1/roommate/profile', $payload())->assertCreated()
            ->assertJsonPath('data.move_in', 'next_month')->assertJsonPath('data.move_in_when', 'next_month')
            ->assertJsonPath('data.exams', ['ssc', 'up_police'])->assertJsonPath('data.home_village', 'Mahmudabad')
            ->assertJsonPath('data.lifestyle.study_hours', 'night');
        $this->assertSame(today()->addDays(30)->toDateString(), $a->roommateProfile->move_in_date->toDateString());

        $b = User::factory()->withRole('tenant')->create();
        $this->actingAs($b)->putJson('/api/v1/roommate/profile', $payload(['move_in_when' => 'now', 'exams' => ['ssc'], 'home_village' => 'Biswan']))->assertCreated()
            ->assertJsonPath('data.move_in', 'now');
        $this->actingAs($b)->putJson('/api/v1/roommate/profile', $payload(['move_in_when' => 'someday']))->assertJsonValidationErrors('move_in_when');
        $this->actingAs($b)->putJson('/api/v1/roommate/profile', $payload(['exams' => ['ssc', 'magic']]))->assertJsonValidationErrors('exams.1');

        // Others see the district, not the village, until both agree.
        $res = $this->actingAs($b)->getJson('/api/v1/roommate/matches?same_exam=1')->assertOk()->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.home_district', 'Sitapur')->assertJsonPath('data.0.home_village', null);
        $this->assertSame('Both preparing for SSC', $res->json('data.0.match.reasons.0'));
        $this->assertStringNotContainsString('Mahmudabad', $res->getContent());
        $this->actingAs($b)->getJson('/api/v1/roommate/matches?same_exam=1&min_score=0')->assertJsonCount(1, 'data');

        $conn = $this->actingAs($b)->postJson('/api/v1/roommate/connections', ['profile_id' => $a->roommateProfile->id])->json('data.id');
        $this->actingAs($a)->patchJson("/api/v1/roommate/connections/{$conn}", ['action' => 'accept'])->assertOk();
        $this->actingAs($b)->getJson('/api/v1/roommate/profiles/'.$a->roommateProfile->id)->assertJsonPath('data.home_village', 'Mahmudabad');
        $this->actingAs($b)->getJson('/api/v1/roommate/connections?type=accepted')->assertJsonPath('data.0.with.home', 'Mahmudabad, Sitapur, Uttar Pradesh');

        // Staff see the full background for moderation.
        $admin = User::factory()->withRole('super_admin')->create();
        $row = collect($this->actingAs($admin)->getJson('/api/v1/admin/roommates')->assertOk()->json('data'))->firstWhere('id', $a->roommateProfile->id);
        $this->assertSame(['Mahmudabad', ['ssc', 'up_police'], 'next_month'], [$row['home_village'], $row['exams'], $row['move_in']]);

        // Someone with no shared exam drops out of the same-exam filter.
        $this->actingAs($b)->putJson('/api/v1/roommate/profile', $payload(['move_in_when' => 'now', 'exams' => ['neet']]))->assertOk();
        $this->actingAs($b)->getJson('/api/v1/roommate/matches?same_exam=1')->assertJsonCount(0, 'data');
    }

    public function test_old_apps_can_still_send_a_date(): void
    {
        $u = $this->userWithProfile(['move_in_date' => now()->addDays(80)->toDateString()]);
        $this->actingAs($u)->getJson('/api/v1/roommate/profile')->assertJsonPath('data.move_in', '2_3_months')->assertJsonPath('data.move_in_when', null);
    }

    public function test_no_phone_number_in_request_or_profile_before_accept(): void
    {
        $a = $this->userWithProfile([], 'Room One');
        $b = $this->userWithProfile([], 'Room Two');

        // Typing a number in the request is refused with a plain message.
        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $b->roommateProfile->id, 'message' => 'hi pls contact me 9335375488'])
            ->assertStatus(422)->assertJsonPath('errors.message.0', RoommateProfile::NO_CONTACT);
        $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $b->roommateProfile->id, 'message' => 'mail me at a.b@gmail.com'])
            ->assertStatus(422);
        // Same in the profile's free text.
        $this->actingAs($a)->putJson('/api/v1/roommate/profile', $this->profilePayload(['intro' => 'call 93353 75488']))
            ->assertStatus(422)->assertJsonPath('errors.intro.0', RoommateProfile::NO_CONTACT);
        $this->actingAs($a)->putJson('/api/v1/roommate/profile', $this->profilePayload(['display_name' => 'Ram 9335375488']))->assertStatus(422)->assertJsonPath('errors.display_name.0', RoommateProfile::NO_CONTACT);

        // A request saved before this check: the number stays hidden until accepted, then shows.
        $id = $this->actingAs($a)->postJson('/api/v1/roommate/connections', ['profile_id' => $b->roommateProfile->id, 'message' => 'hi, rent 4500 ok?'])
            ->assertCreated()->assertJsonPath('data.message', 'hi, rent 4500 ok?')->json('data.id');
        \App\Models\RoommateConnection::whereKey($id)->update(['message' => 'hi pls contact me 9335375488']);
        $b->roommateProfile->update(['intro' => 'whatsapp 9335375488']);
        $this->actingAs($b)->getJson('/api/v1/roommate/connections?type=received')
            ->assertJsonPath('data.0.message', 'hi pls contact me '.\App\Support\ContactMasker::MASK);
        $this->actingAs($a)->getJson('/api/v1/roommate/profiles/'.$b->roommateProfile->id)
            ->assertJsonPath('data.intro', 'whatsapp '.\App\Support\ContactMasker::MASK);
        $this->actingAs($b)->getJson('/api/v1/roommate/profile')->assertJsonPath('data.intro', 'whatsapp 9335375488'); // own

        $this->actingAs($b)->patchJson("/api/v1/roommate/connections/{$id}", ['action' => 'accept'])->assertOk()
            ->assertJsonPath('data.message', 'hi pls contact me 9335375488');
        $this->actingAs($a)->getJson('/api/v1/roommate/profiles/'.$b->roommateProfile->id)
            ->assertJsonPath('data.intro', 'whatsapp 9335375488');
    }
}
