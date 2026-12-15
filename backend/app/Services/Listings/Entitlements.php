<?php

namespace App\Services\Listings;

use App\Models\Property;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\Devices\DeviceLinks;

/**
 * Resolves what a user / listing is allowed under their plans.
 * Account plans (free, business) set the active-listing quota; listing plans (premium, featured)
 * upgrade one listing's photos, video and visibility.
 */
class Entitlements
{
    public function accountPlan(User $user): SubscriptionPlan
    {
        $sub = Subscription::current()->where('user_id', $user->id)->whereNull('property_id')
            ->whereHas('plan', fn ($q) => $q->where('scope', 'account'))
            ->with('plan')->get()->sortByDesc(fn ($s) => $s->plan->max_active_listings ?? PHP_INT_MAX)->first();

        return $sub?->plan ?? $this->freePlan();
    }

    /** Best currently-active listing-level plan, if any. */
    public function listingPlan(Property $property): ?SubscriptionPlan
    {
        if (! $property->exists) {
            return null;
        }

        return Subscription::current()->where('property_id', $property->id)->with('plan')->get()
            ->pluck('plan')->sortByDesc('priority_weight')->first();
    }

    /** null = unlimited */
    public function maxActiveListings(User $user): ?int
    {
        return $this->accountPlan($user)->max_active_listings;
    }

    /**
     * On the free plan the quota is per phone: listings of every account seen on the same phone count together,
     * so a new SIM on the same phone doesn't get fresh free listings. Paid account plans count only their own.
     */
    public function usedActiveListings(User $user, ?Property $except = null): int
    {
        $owners = $this->accountPlan($user)->code === 'free' ? DeviceLinks::sharedUserIds($user) : [$user->id];

        return Property::whereIn('user_id', $owners)->whereIn('status', Property::QUOTA_STATUSES)
            ->when($except?->exists, fn ($q) => $q->whereKeyNot($except->id))->count();
    }

    public function canActivateAnother(User $user, ?Property $except = null): bool
    {
        $max = $this->maxActiveListings($user);

        return $max === null || $this->usedActiveListings($user, $except) < $max;
    }

    public function maxPhotos(Property $property): int
    {
        return max($this->accountPlan($property->owner)->max_photos, $this->listingPlan($property)?->max_photos ?? 0);
    }

    public function allowsVideo(Property $property): bool
    {
        return $this->accountPlan($property->owner)->allow_video || (bool) $this->listingPlan($property)?->allow_video;
    }

    public function freePlan(): SubscriptionPlan
    {
        return SubscriptionPlan::where('code', 'free')->first()
            ?? new SubscriptionPlan(['code' => 'free', 'max_active_listings' => 1, 'max_photos' => 5, 'allow_video' => false]);
    }
}
