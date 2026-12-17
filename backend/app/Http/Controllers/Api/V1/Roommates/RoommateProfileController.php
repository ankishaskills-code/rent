<?php

namespace App\Http\Controllers\Api\V1\Roommates;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Locality;
use App\Models\RoommateConnection;
use App\Models\RoommateProfile;
use App\Models\User;
use App\Services\Roommates\CompatibilityScorer;
use App\Services\Roommates\MatchFinder;
use App\Support\ContactMasker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class RoommateProfileController extends Controller
{
    private const WITH = ['preferences', 'localities', 'city', 'property.city'];

    public function __construct(private CompatibilityScorer $scorer, private MatchFinder $finder) {}

    /** GET /roommate/profile — my profile (null if not created). */
    public function mine(Request $request): JsonResponse
    {
        $p = $request->user()->roommateProfile()->with(self::WITH)->first();
        $blocked = RoommateProfile::isLister($request->user());

        return response()->json(['data' => $p ? $this->present($p, own: true) : null,
            'meta' => ['allowed' => ! $blocked, 'reason' => $blocked ? RoommateProfile::OWNERS_NOT_ALLOWED : null]]);
    }

    /** PUT /roommate/profile — create or update my profile + lifestyle + preferred localities. */
    public function upsert(Request $request): JsonResponse
    {
        $user = $request->user();
        abort_if(RoommateProfile::isLister($user), 403, RoommateProfile::OWNERS_NOT_ALLOWED);
        $data = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:40', RoommateProfile::noContactRule()],
            'age' => ['required', 'integer', 'between:18,80'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'looking_for_gender' => ['required', Rule::in(['male', 'female', 'any'])],
            'occupation' => ['nullable', 'string', 'max:100'],
            'occupation_type' => ['required', Rule::in(['student', 'working', 'other'])],
            'city_id' => ['required', Rule::exists('cities', 'id')->where('is_active', true)],
            'budget_min' => ['required', 'integer', 'between:50000,10000000'],             // paise
            'budget_max' => ['required', 'integer', 'between:50000,10000000', 'gte:budget_min'],
            // New apps send a plain choice; older apps still send a date.
            'move_in_when' => ['required_without:move_in_date', Rule::in(array_keys(RoommateProfile::MOVE_IN_CHOICES))],
            'move_in_date' => ['required_without:move_in_when', 'date', 'after_or_equal:today', 'before:+1 year'],
            'qualification' => ['sometimes', 'nullable', Rule::in(RoommateProfile::QUALIFICATIONS)],
            'qualification_subject' => ['sometimes', 'nullable', 'string', 'max:80'],
            'activities' => ['sometimes', 'nullable', 'array', 'max:4'],
            'activities.*' => ['distinct', Rule::in(RoommateProfile::ACTIVITIES)],
            'course' => ['sometimes', 'nullable', 'string', 'max:80', RoommateProfile::noContactRule()],
            'college' => ['sometimes', 'nullable', 'string', 'max:120', RoommateProfile::noContactRule()],
            'exams' => ['sometimes', 'nullable', 'array', 'max:5'],
            'exams.*' => ['distinct', Rule::in(RoommateProfile::EXAMS)],
            'exam_other' => ['sometimes', 'nullable', 'string', 'max:60', RoommateProfile::noContactRule()],
            'coaching' => ['sometimes', 'nullable', 'string', 'max:120', RoommateProfile::noContactRule()],
            'home_state' => ['sometimes', 'nullable', 'string', 'max:60'],
            'home_district' => ['sometimes', 'nullable', 'string', 'max:80'],
            'home_village' => ['sometimes', 'nullable', 'string', 'max:80'],
            'sharing_pref' => ['required', Rule::in(['private', 'shared', 'any'])],
            'has_room' => ['sometimes', 'boolean'],
            'property_id' => ['nullable', 'string', 'size:26'],
            'intro' => ['nullable', 'string', 'max:600', RoommateProfile::noContactRule()],
            'is_visible' => ['sometimes', 'boolean'],
            'locality_ids' => ['sometimes', 'array', 'max:5'],
            'locality_ids.*' => ['integer', 'distinct'],
            'lifestyle.food' => ['sometimes', Rule::in(['veg', 'nonveg', 'eggetarian', 'any'])],
            'lifestyle.smoking' => ['sometimes', Rule::in(['no', 'yes', 'outside'])],
            'lifestyle.drinking' => ['sometimes', Rule::in(['no', 'socially', 'yes'])],
            'lifestyle.sleep_schedule' => ['sometimes', Rule::in(['early', 'late', 'flexible'])],
            'lifestyle.study_hours' => ['sometimes', 'nullable', Rule::in(['morning', 'day', 'night'])],
            'lifestyle.cleanliness' => ['sometimes', 'integer', 'between:1,5'],
            'lifestyle.guests' => ['sometimes', Rule::in(['rarely', 'sometimes', 'often'])],
            'lifestyle.pets_ok' => ['sometimes', 'boolean'],
            'lifestyle.languages' => ['sometimes', 'array', 'max:5'],
            'lifestyle.languages.*' => ['string', 'max:20'],
        ], [
            // Plain words (budgets are stored in paise, so the default messages showed confusing numbers).
            'display_name.required' => 'Enter your name (2 to 40 letters).',
            'display_name.string' => 'Enter your name (2 to 40 letters).',
            'display_name.min' => 'Enter your name (2 to 40 letters).',
            'display_name.max' => 'Enter your name (2 to 40 letters).',
            'age.*' => 'Enter your age (18 to 80).',
            'budget_min.*' => 'Budget from must be between ₹500 and ₹1,00,000.',
            'budget_max.gte' => '"Budget up to" must be the same as or more than "Budget from".',
            'budget_max.*' => 'Budget up to must be between ₹500 and ₹1,00,000.',
            'move_in_when.*' => 'Choose when you want to move in.',
            'intro.max' => 'Keep the short intro under 600 letters.',
        ]);

        if (isset($data['move_in_when'])) {
            $data['move_in_date'] = today()->addDays(RoommateProfile::MOVE_IN_CHOICES[$data['move_in_when']])->toDateString();
        } else {
            $data['move_in_when'] = null; // an exact date from an older app
        }
        foreach (['activities', 'exams'] as $k) {
            if (array_key_exists($k, $data)) {
                $data[$k] = $data[$k] ? array_values($data[$k]) : null;
            }
        }
        if (array_key_exists('exams', $data) && ! in_array('other', $data['exams'] ?? [], true)) {
            $data['exam_other'] = null;
        }

        $localityIds = collect($data['locality_ids'] ?? [])->unique();
        if ($localityIds->isNotEmpty()) {
            $valid = Locality::active()->where('city_id', $data['city_id'])->whereIn('id', $localityIds)->pluck('id');
            abort_if($valid->count() !== $localityIds->count(), 422, 'Preferred localities must be in the selected city.');
        }

        $propertyId = null;
        if (! empty($data['property_id'])) {
            $propertyId = $user->properties()->where('public_id', strtolower($data['property_id']))->value('id');
            abort_unless($propertyId, 422, 'You can only link your own listing.');
        }

        $profile = DB::transaction(function () use ($user, $data, $localityIds, $propertyId) {
            $profile = RoommateProfile::withTrashed()->where('user_id', $user->id)->first() ?? new RoommateProfile;
            if ($profile->trashed()) {
                $profile->restore();
            }
            $profile->fill(collect($data)->except(['locality_ids', 'lifestyle', 'property_id'])->all());
            $profile->property_id = $propertyId;
            $profile->user_id = $user->id;
            $profile->save();

            $profile->preferences()->updateOrCreate([], $data['lifestyle'] ?? []);

            // Same person, same details: fill the blanks of the tenant profile (used for contact unlocks) and the
            // account name, never overwriting what they already entered there.
            $tp = $user->tenantProfile()->firstOrNew();
            foreach (['gender', 'occupation_type', 'occupation'] as $k) {
                if (! $tp->{$k} && ! empty($data[$k])) {
                    $tp->{$k} = $data[$k];
                }
            }
            $tp->user_id = $user->id;
            $tp->save();
            if (trim((string) $user->name) === '') {
                $user->forceFill(['name' => $data['display_name']])->save();
            }
            if (array_key_exists('locality_ids', $data)) {
                $profile->localities()->sync($localityIds->all());
            }

            return $profile;
        });

        return response()->json(['data' => $this->present($profile->fresh(self::WITH), own: true)], $profile->wasRecentlyCreated ? 201 : 200);
    }

    /** POST /roommate/profile/photo — optional photo (re-encoded, EXIF stripped). */
    public function photo(Request $request): JsonResponse
    {
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:min_width=200,min_height=200']]);
        $profile = $request->user()->roommateProfile()->firstOrFail();

        $processed = app(\App\Services\Listings\ImageProcessor::class)->process($request->file('photo')->getRealPath());
        $path = 'roommates/'.$profile->id.'-'.bin2hex(random_bytes(4)).'.webp';
        Storage::disk('public')->put($path, $processed['variants']['thumb'], 'public');
        if ($profile->photo_path) {
            Storage::disk('public')->delete($profile->photo_path);
        }
        $profile->forceFill(['photo_path' => $path])->save();

        return response()->json(['data' => $this->present($profile->fresh(self::WITH), own: true)]);
    }

    /** DELETE /roommate/profile — remove my profile from discovery. */
    public function destroy(Request $request): JsonResponse
    {
        $request->user()->roommateProfile()->first()?->delete();

        return response()->json(['message' => 'Roommate profile removed.']);
    }

    /** GET /roommate/matches?min_score=&page= — ranked compatible profiles in my city. */
    public function matches(Request $request): JsonResponse
    {
        $f = $request->validate(['min_score' => ['nullable', 'integer', 'between:0,100'], 'page' => ['nullable', 'integer', 'min:1'], 'same_exam' => ['nullable', 'boolean']]);
        abort_if(RoommateProfile::isLister($request->user()), 403, RoommateProfile::OWNERS_NOT_ALLOWED);
        $me = $request->user()->roommateProfile()->first();
        abort_unless($me, 409, 'Create your roommate profile first.');

        $all = $this->finder->find($me, $f['min_score'] ?? 0);
        if (! empty($f['same_exam'])) {
            $mine = $me->exams ?? [];
            $all = $all->filter(fn ($row) => array_intersect($mine, $row['profile']->exams ?? []) !== [])->values();
        }
        $perPage = 20;
        $page = $f['page'] ?? 1;
        $statuses = $this->connectionStatuses($me->user_id, $all->pluck('profile.user_id'));

        return response()->json([
            'data' => $all->forPage($page, $perPage)->map(fn ($row) => $this->present($row['profile'], connected: ($statuses[$row['profile']->user_id]['status'] ?? null) === 'accepted')
                + ['match' => $row['match'], 'connection' => $statuses[$row['profile']->user_id] ?? null])->values(),
            'meta' => ['total' => $all->count(), 'current_page' => $page, 'last_page' => max(1, (int) ceil($all->count() / $perPage)),
                'disclaimer' => CompatibilityScorer::DISCLAIMER],
        ]);
    }

    /** GET /roommate/profiles/{id} — another user's profile with my compatibility score. */
    public function show(Request $request, int $id): JsonResponse
    {
        $profile = RoommateProfile::discoverable()->with(self::WITH)->findOrFail($id);
        $viewer = $request->user();
        abort_if(Block::between($viewer->id, $profile->user_id), 404);

        $me = $viewer->roommateProfile()->with('preferences', 'localities')->first();
        $match = $me && $me->id !== $profile->id ? $this->scorer->score($me, $profile) : null;

        $connection = $this->connectionStatuses($viewer->id, collect([$profile->user_id]))[$profile->user_id] ?? null;

        return response()->json(['data' => $this->present($profile, own: $profile->user_id === $viewer->id, connected: ($connection['status'] ?? null) === 'accepted') + [
            'match' => $match,
            'connection' => $connection,
        ], 'meta' => ['disclaimer' => CompatibilityScorer::DISCLAIMER]]);
    }

    /** status of my connection with each user: pending_sent | pending_received | accepted | rejected */
    private function connectionStatuses(int $me, $userIds): array
    {
        return RoommateConnection::where(fn ($q) => $q->where('requester_id', $me)->whereIn('receiver_id', $userIds))
            ->orWhere(fn ($q) => $q->where('receiver_id', $me)->whereIn('requester_id', $userIds))
            ->get()->mapWithKeys(function ($c) use ($me) {
                $other = $c->requester_id === $me ? $c->receiver_id : $c->requester_id;
                $status = $c->status === 'pending' ? ($c->requester_id === $me ? 'pending_sent' : 'pending_received') : $c->status;

                return [$other => ['id' => $c->id, 'status' => $status]];
            })->all();
    }

    /** Public view: no exact age, phone or user contact details. The village shows only to oneself and accepted connections. */
    private function present(RoommateProfile $p, bool $own = false, bool $connected = false): array
    {
        $pref = $p->preferences;
        // Text typed before the no-contact check: hide any number / email / link from others until both agreed.
        $hide = fn (?string $v) => $v === null || $own || $connected ? $v : ContactMasker::mask($v);

        return [
            'id' => $p->id,
            'user_id' => $p->user_id,
            'display_name' => $hide($p->display_name),
            'photo_url' => $p->photo_path ? Storage::disk('public')->url($p->photo_path) : null,
            'age' => $own ? $p->age : null,
            'age_band' => $p->ageBand(),
            'gender' => $p->gender,
            'looking_for_gender' => $p->looking_for_gender,
            'occupation' => $p->occupation,
            'occupation_type' => $p->occupation_type,
            'city' => $p->city?->only(['id', 'name', 'slug']),
            'budget_min' => $p->budget_min,
            'budget_max' => $p->budget_max,
            'move_in_date' => $own ? $p->move_in_date->toDateString() : null,
            'move_in_month' => $p->moveInFrom()->format('M Y'),
            'move_in' => $p->moveInLabel(), // now|15_days|next_month|2_3_months|flexible
            'move_in_when' => $own ? $p->move_in_when : null,
            'qualification' => $p->qualification,
            'qualification_subject' => $p->qualification_subject,
            'activities' => $p->activities ?? [],
            'course' => $hide($p->course),
            'college' => $hide($p->college),
            'exams' => $p->exams ?? [],
            'exam_other' => $hide($p->exam_other),
            'coaching' => $hide($p->coaching),
            'home_state' => $p->home_state,
            'home_district' => $p->home_district,
            'home_village' => $own || $connected ? $p->home_village : null,
            'sharing_pref' => $p->sharing_pref,
            'has_room' => $p->has_room,
            'linked_listing' => $p->property && $p->property->status === 'active'
                ? ['id' => $p->property->public_id, 'title' => $p->property->title, 'url_path' => $p->property->publicPath()] : null,
            'localities' => $p->localities->map->only(['id', 'name', 'slug'])->values(),
            'lifestyle' => $pref?->only(['food', 'smoking', 'drinking', 'sleep_schedule', 'study_hours', 'cleanliness', 'guests', 'pets_ok', 'languages']),
            'intro' => $hide($p->intro),
            'is_visible' => $own ? $p->is_visible : null,
            'updated_at' => $p->updated_at,
        ];
    }
}
