<?php

namespace App\Jobs;

use App\Models\User;
use App\Notifications\ActivityNotification;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Notification;

class SendBroadcast implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $data, public int $adminId) {}

    public function handle(): void
    {
        $q = User::where('status', User::STATUS_ACTIVE);
        match ($this->data['audience']) {
            'tenants' => $q->role('tenant'),
            'owners' => $q->role(['owner', 'pg_owner', 'agent']),
            default => null,
        };
        if (! empty($this->data['city_id'])) {
            $city = $this->data['city_id'];
            $q->where(fn ($w) => $w->whereHas('tenantProfile', fn ($t) => $t->where('preferred_city_id', $city))
                ->orWhereHas('properties', fn ($p) => $p->where('city_id', $city))
                ->orWhereHas('roommateProfile', fn ($r) => $r->where('city_id', $city)));
        }
        $q->chunkById(500, fn ($users) => Notification::send($users, new ActivityNotification(
            'announcement', $this->data['title'], $this->data['body'], ['link' => $this->data['link'] ?? null])));
    }
}
