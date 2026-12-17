<?php

namespace App\Services\Engagement;

use App\Models\ContactUnlock;
use App\Models\Conversation;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\Billing;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Facades\DB;

/**
 * Who may see an owner's phone, WhatsApp and exact address — and, in chat, any numbers or links either side types.
 *
 * A tenant must (1) complete registration (name, gender, student/working) and (2) unlock the listing, using one of
 * the free unlocks (setting `free_contact_unlocks`, default 3) or a credit from an active tenant plan. An unlock is
 * permanent for that listing. Once unlocked, the owner also sees the tenant's phone.
 */
class ContactAccess
{
    /** Anti-scraping cap on NEW unlocks per user per day, even with paid credits. */
    public const DAILY_UNLOCK_LIMIT = 30;

    public function freeTotal(): int
    {
        return max(0, (int) Setting::get('free_contact_unlocks', 3));
    }

    /** Registration fields still missing before a tenant may unlock contacts. */
    public function missingProfile(User $user): array
    {
        $tp = $user->tenantProfile()->first(); // fresh read: the profile may have just been completed
        // A roommate profile already has these, so a roommate is never asked for them a second time.
        $rp = $user->roommateProfile()->first();
        $missing = [];
        if (trim((string) $user->name) === '') {
            $missing[] = 'name';
        }
        if (! ($tp?->gender ?? $rp?->gender)) {
            $missing[] = 'gender';
        }
        if (! ($tp?->occupation_type ?? $rp?->occupation_type)) {
            $missing[] = 'occupation_type';
        }

        return $missing;
    }

    /** Current tenant-plan subscriptions with credits left, soonest-expiring first. */
    private function creditSubscriptions(User $user)
    {
        return Subscription::current()->where('user_id', $user->id)
            ->whereHas('plan', fn ($q) => $q->where('scope', 'tenant'))
            ->whereColumn('credits_used', '<', 'credits_total')
            ->orderBy('ends_at');
    }

    public function status(User $user): array
    {
        $freeUsed = ContactUnlock::where('user_id', $user->id)->where('source', 'free')->count();
        $subs = $this->creditSubscriptions($user)->with('plan')->get();
        $freeTotal = $this->freeTotal();
        $missing = $this->missingProfile($user);
        $allFree = ! Billing::paidPlansEnabled();
        if ($allFree) {
            // No count while everything is free; older apps read free_left, so give them today's remaining allowance.
            $freeUsed = 0;
            $freeTotal = max(0, self::DAILY_UNLOCK_LIMIT - ContactUnlock::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count());
        }

        return [
            'all_free' => $allFree,
            'tenant_registered' => ! $user->needsTenantRegistration(),
            'profile_complete' => $missing === [],
            'missing_fields' => $missing,
            'free_total' => $freeTotal,
            'free_used' => min($freeUsed, $freeTotal),
            'free_left' => max(0, $freeTotal - $freeUsed),
            'plan_credits_left' => (int) $subs->sum(fn ($s) => $s->credits_total - $s->credits_used),
            'plans' => $subs->map(fn ($s) => [
                'code' => $s->plan->code, 'name' => $s->plan->name,
                'credits_left' => $s->credits_total - $s->credits_used, 'credits_total' => $s->credits_total, 'ends_at' => $s->ends_at,
            ])->values(),
            'unlocked_count' => ContactUnlock::where('user_id', $user->id)->count(),
        ];
    }

    public function isUnlocked(User $user, Property $property): bool
    {
        if ($user->id === $property->user_id) {
            return true;
        }

        return ContactUnlock::where('user_id', $user->id)->where('property_id', $property->id)->exists();
    }

    /**
     * Unlocks a listing for a tenant, spending a free unlock first, then a plan credit.
     * Idempotent: an already-unlocked listing costs nothing. Throws a JSON 422 (profile incomplete),
     * 402 (no free unlocks or credits left) or 429 (daily cap).
     */
    /** Roommate-only accounts are asked to also register as a tenant before contacting owners (409, code below). */
    public static function requireTenant(User $user): void
    {
        if ($user->needsTenantRegistration()) {
            throw new HttpResponseException(response()->json(['code' => 'tenant_registration_needed',
                'message' => 'You signed up to find a roommate. Register as a tenant too (same account) to contact owners.'], 409));
        }
    }

    public function unlock(User $user, Property $property): ContactUnlock
    {
        self::requireTenant($user);
        if ($existing = ContactUnlock::where('user_id', $user->id)->where('property_id', $property->id)->first()) {
            return $existing;
        }
        if ($missing = $this->missingProfile($user)) {
            $this->fail(422, 'profile_incomplete', 'Complete your registration to unlock owner contacts.', ['missing_fields' => $missing]);
        }
        $today = ContactUnlock::where('user_id', $user->id)->where('created_at', '>=', now()->startOfDay())->count();
        if ($today >= self::DAILY_UNLOCK_LIMIT) {
            $this->fail(429, 'daily_limit', 'You have unlocked many contacts today. Please try again tomorrow.');
        }

        $unlock = DB::transaction(function () use ($user, $property) {
            // Serialise unlocks per user so two quick taps can't both spend the last free unlock or credit.
            User::whereKey($user->id)->lockForUpdate()->first();
            if ($again = ContactUnlock::where('user_id', $user->id)->where('property_id', $property->id)->first()) {
                return $again;
            }

            if (! Billing::paidPlansEnabled()) {
                // Launch: free for everyone, and it doesn't use up the free unlocks counted once plans start.
                return ContactUnlock::create(['user_id' => $user->id, 'property_id' => $property->id, 'source' => 'launch']);
            }
            $freeUsed = ContactUnlock::where('user_id', $user->id)->where('source', 'free')->count();
            if ($freeUsed < $this->freeTotal()) {
                return ContactUnlock::create(['user_id' => $user->id, 'property_id' => $property->id, 'source' => 'free']);
            }

            $sub = $this->creditSubscriptions($user)->lockForUpdate()->first();
            if (! $sub) {
                return null;
            }
            $sub->increment('credits_used');

            return ContactUnlock::create(['user_id' => $user->id, 'property_id' => $property->id, 'source' => 'plan', 'subscription_id' => $sub->id]);
        });

        if (! $unlock) {
            $this->fail(402, 'plan_required', 'You have used your free contact unlocks. Buy a tenant plan to unlock more owners.');
        }
        if ($unlock->wasRecentlyCreated) {
            PropertyStats::bump($property, 'contact_reveals');
            AuditLogger::log('listing.contact_unlocked', $property, null, ['source' => $unlock->source]);
        }

        return $unlock;
    }

    /**
     * An enquiry chat is "open" (numbers and links shown, phones shared) once the tenant has unlocked its listing.
     * Roommate chats are always open: both people accepted the connection.
     */
    public function conversationOpen(Conversation $conv): bool
    {
        // A roommate chat where one side is (now) an owner / PG owner / agent: numbers in messages stay hidden,
        // so roommate matching can't be used to skip the listing's contact unlock.
        if ($conv->context_type === 'roommate') {
            return ! $conv->participants()->with('user')->get()->contains(fn ($p) => \App\Models\RoommateProfile::isLister($p->user));
        }
        if ($conv->context_type !== 'enquiry' || ! $conv->property_id) {
            return true;
        }

        // No caching on purpose: the service may live inside a controller instance that outlives one request.
        $ownerId = Property::withTrashed()->whereKey($conv->property_id)->value('user_id');
        $tenantIds = $conv->participants()->where('user_id', '!=', $ownerId)->pluck('user_id');

        return $tenantIds->isNotEmpty() && ContactUnlock::where('property_id', $conv->property_id)
            ->whereIn('user_id', $tenantIds)->exists();
    }

    /** Whether contact details between this tenant and the owner of this listing may be shown. */
    public function pairOpen(int $tenantId, int $propertyId): bool
    {
        return ContactUnlock::where('user_id', $tenantId)->where('property_id', $propertyId)->exists();
    }

    private function fail(int $status, string $code, string $message, array $extra = []): never
    {
        throw new HttpResponseException(response()->json(['message' => $message, 'code' => $code] + $extra, $status));
    }
}
