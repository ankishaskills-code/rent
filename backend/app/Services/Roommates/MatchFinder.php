<?php

namespace App\Services\Roommates;

use App\Models\Block;
use App\Models\RoommateProfile;
use Illuminate\Support\Collection;

/** Finds candidate profiles with SQL hard filters, then ranks them by compatibility score. */
class MatchFinder
{
    public const POOL_LIMIT = 500;

    public function __construct(private CompatibilityScorer $scorer) {}

    /** @return Collection<int, array{profile: RoommateProfile, match: array}> */
    public function find(RoommateProfile $me, int $minScore = 0): Collection
    {
        $blocked = Block::where('blocker_id', $me->user_id)->pluck('blocked_id')
            ->merge(Block::where('blocked_id', $me->user_id)->pluck('blocker_id'));

        $candidates = RoommateProfile::discoverable()
            ->where('city_id', $me->city_id)
            ->where('user_id', '!=', $me->user_id)
            ->whereNotIn('user_id', $blocked)
            // Mutual gender preference
            ->when($me->looking_for_gender !== 'any', fn ($q) => $q->where('gender', $me->looking_for_gender))
            ->whereIn('looking_for_gender', ['any', $me->gender])
            // Broad budget & date window keeps the pool relevant
            ->where('budget_max', '>=', (int) ($me->budget_min * 0.7))
            ->where('budget_min', '<=', (int) ($me->budget_max * 1.3))
            ->where('move_in_date', '<=', $me->moveInFrom()->addDays(90)) // past dates mean "ready now"
            ->where(fn ($q) => $q->where('move_in_date', '>=', $me->moveInFrom()->subDays(90))->orWhere('move_in_when', 'flexible'))
            ->with(['preferences', 'localities', 'city', 'property.city'])
            ->latest('updated_at')->limit(self::POOL_LIMIT)->get();

        $me->loadMissing('preferences', 'localities');

        return $candidates
            ->map(fn ($p) => ['profile' => $p, 'match' => $this->scorer->score($me, $p)])
            ->filter(fn ($row) => $row['match']['score'] >= $minScore)
            ->sortByDesc(fn ($row) => [$row['match']['score'], $row['profile']->updated_at->timestamp])
            ->values();
    }
}
