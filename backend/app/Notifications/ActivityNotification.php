<?php

namespace App\Notifications;

use App\Models\DeviceToken;
use App\Notifications\Channels\FcmChannel;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Marketplace events (new enquiry, message, visit, connection, subscription…).
 * Always stored in-app; also pushed to the user's phones unless they turned push off for this event.
 * Queued, and dispatched only after the surrounding DB transaction commits.
 */
class ActivityNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const EVENTS = ['new_enquiry', 'new_message', 'visit_request', 'visit_confirmed', 'visit_rescheduled', 'visit_cancelled',
        'connection_request', 'connection_accepted', 'subscription_purchased', 'subscription_expiring', 'availability_update', 'listing_alert', 'listing_reminder', 'announcement'];

    public function __construct(
        public string $event,
        public string $title,
        public string $body,
        public array $data = [],
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        $channels = ['database'];
        $pushOff = DB::table('notification_preferences')->where('user_id', $notifiable->getKey())
            ->where('event', $this->event)->where('channel', 'push')->where('enabled', false)->exists();
        if (! $pushOff && DeviceToken::where('user_id', $notifiable->getKey())->exists()) {
            $channels[] = FcmChannel::class;
        }

        return $channels;
    }

    public function toArray(object $notifiable): array
    {
        return ['event' => $this->event, 'title' => $this->title, 'body' => $this->body] + $this->data;
    }

    public function toFcm(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'data' => ['event' => $this->event] + $this->data];
    }
}
