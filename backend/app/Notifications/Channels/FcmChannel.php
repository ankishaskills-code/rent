<?php

namespace App\Notifications\Channels;

use App\Models\DeviceToken;
use App\Services\Push\FcmClient;
use Illuminate\Notifications\Notification;

class FcmChannel
{
    public function __construct(private FcmClient $fcm) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $this->fcm->configured() || ! method_exists($notification, 'toFcm')) {
            return;
        }
        $msg = $notification->toFcm($notifiable);
        foreach (DeviceToken::where('user_id', $notifiable->getKey())->pluck('token') as $token) {
            $this->fcm->send($token, $msg['title'], $msg['body'], $msg['data'] ?? []);
        }
    }
}
