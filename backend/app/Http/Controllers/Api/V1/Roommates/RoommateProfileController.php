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

        return response()->json(['data' => $p ? $this->present($p, own: true) : null]);
    }

    /** PUT /roommate/profile — create or update my profile + lifestyle + preferred localities. */
    public function upsert(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'display_name' => ['required', 'string', 'min:2', 'max:40'],
            'age' => ['required', 'integer', 'between:18,80'],
            'gender' => ['required', Rule::in(['male', 'female', 'other'])],
            'looking_for_gender' => ['required', Rule::in(['male', 'female', 'any'])],
            'occupation' => ['nullable', 'string', 'max:100'],
            'occupation_type' => ['required', Rule::in(['student', 'working', 'other'])],
            'city_id' => ['required', Rule::exists('cities', 'id')->where('is_active', true)],
            'budget_min' => ['required', 'integer', 'between:50000,10000000'],             // paise
            'budget_max' => ['required', 'integer', 'between:50000,10000000', 'gte:budget_min'],
            'move_in_date' => ['required', 'date', 'after_or_equal:today', 'before:+1 year'],
            'sharing_pref' => ['required', Rule::in(['private', 'shared', 'any'])],
            'has_room' => ['sometimes', 'boolean'],
            'property_id' => ['nullable', 'string', 'size:26'],
            'intro' => ['nullable', 'string', 'max:600'],
            'is_visible' => ['sometimes', 'boolean'],
            'locality_ids' => ['sometimes', 'array', 'max:5'],
            'locality_ids.*' => ['integer', 'distinct'],
            'lifestyle.food' => ['sometimes', Rule::in(['veg', 'nonveg', 'eggetarian', 'any'])],
            'lifestyle.smoking' => ['sometimes', Rule::in(['no', 'yes', 'outside'])],
            'lifestyle.drinking' => ['sometimes', Rule::in(['no', 'socially', 'yes'])],
            'lifestyle.sleep_schedule' => ['sometimes', Rule::in(['early', 'late', 'flexible'])],
            'lifestyle.cleanliness' => ['sometimes', 'integer', 'between:1,5'],
            'lifestyle.guests' => ['sometimes', Rule::in(['rarely', 'sometimes', 'often'])],
            'lifestyle.pets_ok' => ['sometimes', 'boolean'],
            'lifestyle.languages' => ['sometimes', 'array', 'max:5'],
            'lifestyle.languages.*' => ['string', 'max:20'],
        ]);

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
        $f = $request->validate(['min_score' => ['nullable', 'integer', 'between:0,100'], 'page' => ['nullable', 'integer', 'min:1']]);
        $me = $request->user()->roommateProfile()->first();
        abort_unless($me, 409, 'Create your roommate profile first.');

        $all = $this->finder->find($me, $f['min_score'] ?? 0);
        $perPage = 20;
        $page = $f['page'] ?? 1;
        $statuses = $this->connectionStatuses($me->user_id, $all->pluck('profile.user_id'));

        return response()->json([
            'data' => $all->forPage($page, $perPage)->map(fn ($row) => $this->present($row['profile'])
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

        return response()->json(['data' => $this->present($profile, own: $profile->user_id === $viewer->id) + [
            'match' => $match,
            'connection' => $this->connectionStatuses($viewer->id, collect([$profile->user_id]))[$profile->user_id] ?? null,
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

    /** Public view: no exact age, phone or user contact details. */
    private function present(RoommateProfile $p, bool $own = false): array
    {
        $pref = $p->preferences;

        return [
            'id' => $p->id,
            'user_id' => $p->user_id,
            'display_name' => $p->display_name,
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
            'move_in_month' => $p->move_in_date->format('M Y'),
            'sharing_pref' => $p->sharing_pref,
            'has_room' => $p->has_room,
            'linked_listing' => $p->property && $p->property->status === 'active'
                ? ['id' => $p->property->public_id, 'title' => $p->property->title, 'url_path' => $p->property->publicPath()] : null,
            'localities' => $p->localities->map->only(['id', 'name', 'slug'])->values(),
            'lifestyle' => $pref?->only(['food', 'smoking', 'drinking', 'sleep_schedule', 'cleanliness', 'guests', 'pets_ok', 'languages']),
            'intro' => $p->intro,
            'is_visible' => $own ? $p->is_visible : null,
            'updated_at' => $p->updated_at,
        ];
    }
}
