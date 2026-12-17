<?php

namespace App\Jobs;

use App\Http\Controllers\Api\V1\PropertySearchController;
use App\Models\Property;
use App\Models\SearchAlert;
use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/** A listing just went live: tell renters whose saved search matches it (once per renter per listing). */
class NotifySearchAlerts implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int $propertyId) {}

    public function handle(): void
    {
        $property = Property::published()->with(['city', 'locality', 'category'])->find($this->propertyId);
        if (! $property || ! $property->city) {
            return;
        }

        SearchAlert::where('city_id', $property->city_id)->where('is_active', true)
            ->where('user_id', '!=', $property->user_id)
            ->whereHas('user', fn ($u) => $u->where('status', User::STATUS_ACTIVE))->with('user')
            ->chunkById(200, function ($alerts) use ($property) {
                foreach ($alerts as $alert) {
                    if (! $this->matches($alert, $property)) {
                        continue;
                    }
                    // The unique (user, listing) row makes this safe against retries and overlapping alerts.
                    $inserted = DB::table('search_alert_sends')->insertOrIgnore([
                        'user_id' => $alert->user_id, 'property_id' => $property->id, 'search_alert_id' => $alert->id, 'created_at' => now(),
                    ]);
                    if (! $inserted) {
                        continue;
                    }
                    $alert->increment('sent_count', 1, ['last_sent_at' => now()]);
                    $alert->user->notify(new ActivityNotification(
                        'listing_alert',
                        'New listing for you',
                        $this->summary($property),
                        ['property_id' => strtolower($property->public_id), 'alert_id' => $alert->id],
                    ));
                }
            });
    }

    private function matches(SearchAlert $alert, Property $property): bool
    {
        $q = Property::published()->whereKey($property->id)->where('properties.city_id', $property->city_id);
        try {
            PropertySearchController::applyFilters($q, $alert->filters ?? [], $property->city);
        } catch (\Throwable) {
            return false; // e.g. a category that was removed since the alert was saved
        }

        return $q->exists();
    }

    private function summary(Property $p): string
    {
        $rent = $p->rent ? ' · ₹'.number_format(intdiv((int) $p->rent, 100)).($p->purpose === 'sale' ? ' (for sale)' : '/month') : '';

        $area = $p->locality && ! str_contains(mb_strtolower($p->title), mb_strtolower($p->locality->name)) ? ' in '.$p->locality->name : '';

        return mb_strimwidth($p->title, 0, 70, '…').$area.$rent;
    }
}
