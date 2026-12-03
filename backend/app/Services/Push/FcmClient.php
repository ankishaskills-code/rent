<?php

namespace App\Services\Push;

use App\Models\DeviceToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Firebase Cloud Messaging HTTP v1 client. Authenticates with a service-account JSON
 * (path in FCM_CREDENTIALS_PATH, kept outside the repo) via a signed JWT → OAuth access token.
 */
class FcmClient
{
    public function configured(): bool
    {
        $path = config('rentmatch.fcm.credentials');

        return (bool) config('rentmatch.fcm.project_id') && $path && is_readable($path);
    }

    /** Sends to one device. Returns false (and deletes the token) when the device is no longer registered. */
    public function send(string $token, string $title, string $body, array $data = []): bool
    {
        $res = Http::timeout(10)->withToken($this->accessToken())->post(
            'https://fcm.googleapis.com/v1/projects/'.config('rentmatch.fcm.project_id').'/messages:send',
            ['message' => [
                'token' => $token,
                'notification' => ['title' => mb_substr($title, 0, 100), 'body' => mb_substr($body, 0, 240)],
                'data' => array_map('strval', array_filter($data, fn ($v) => $v !== null && is_scalar($v))),
                'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'activity']],
            ]],
        );

        if ($res->successful()) {
            return true;
        }
        $code = $res->json('error.details.0.errorCode') ?? $res->json('error.status');
        if ($res->status() === 404 || in_array($code, ['UNREGISTERED', 'INVALID_ARGUMENT'], true)) {
            DeviceToken::where('token', $token)->delete(); // app uninstalled / token rotated
            return false;
        }
        Log::warning('FCM send failed', ['status' => $res->status(), 'code' => $code]);

        return false;
    }

    private function accessToken(): string
    {
        return Cache::remember('fcm.access_token', 3000, function () {
            $sa = json_decode((string) file_get_contents(config('rentmatch.fcm.credentials')), true);
            if (! is_array($sa) || empty($sa['private_key']) || empty($sa['client_email'])) {
                throw new RuntimeException('Invalid FCM service account file.');
            }
            $now = time();
            $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
            $unsigned = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])).'.'.$b64(json_encode([
                'iss' => $sa['client_email'], 'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600,
            ]));
            openssl_sign($unsigned, $sig, $sa['private_key'], OPENSSL_ALGO_SHA256);

            $res = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $unsigned.'.'.$b64($sig),
            ]);
            if (! $res->successful() || ! $res->json('access_token')) {
                throw new RuntimeException('FCM auth failed ('.$res->status().')');
            }

            return $res->json('access_token');
        });
    }
}
