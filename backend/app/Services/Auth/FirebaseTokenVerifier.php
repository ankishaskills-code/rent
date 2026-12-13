<?php

namespace App\Services\Auth;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * Verifies Firebase Authentication ID tokens issued after phone-number sign-in.
 * Follows Google's rules for verifying ID tokens without the Admin SDK:
 * RS256, signed by a current securetoken key, aud = project id, iss = securetoken/<project>,
 * not expired, issued in the past, non-empty sub, signed in with the "phone" provider.
 */
class FirebaseTokenVerifier
{
    public const CERTS_URL = 'https://www.googleapis.com/robot/v1/metadata/x509/securetoken@system.gserviceaccount.com';

    private const SKEW = 60; // seconds of clock drift allowed

    private const CACHE_KEY = 'firebase.securetoken.certs';

    /** Set when Google's keys could not be downloaded during this request. */
    private bool $fetchFailed = false;

    public function __construct(private string $projectId, private ?string $emulatorHost = null) {}

    /** Returns the verified phone number in E.164 form (e.g. +919839012345). */
    public function verifyPhoneToken(string $idToken): string
    {
        $claims = $this->verify($idToken);

        if (($claims['firebase']['sign_in_provider'] ?? null) !== 'phone' || empty($claims['phone_number'])) {
            throw $this->invalid('Sign in with your mobile number.');
        }

        return (string) $claims['phone_number'];
    }

    /** @return array<string, mixed> verified claims */
    public function verify(string $idToken): array
    {
        if ($this->projectId === '') {
            throw new RuntimeException('Firebase project id is not configured.');
        }

        $parts = explode('.', $idToken);
        if (count($parts) !== 3) {
            throw $this->invalid();
        }
        [$h, $p, $s] = $parts;
        $header = $this->json($h);
        $claims = $this->json($p);

        if ($this->emulatorHost !== null) {
            // Auth emulator tokens are unsigned. Only allowed outside production (see AppServiceProvider).
            if (($header['alg'] ?? null) !== 'none') {
                throw $this->invalid();
            }
        } else {
            if (($header['alg'] ?? null) !== 'RS256' || empty($header['kid'])) {
                throw $this->invalid();
            }
            $cert = $this->certs()[$header['kid']] ?? $this->certs(refresh: true)[$header['kid']] ?? null;
            if ($cert === null && $this->fetchFailed) {
                // We couldn't reach Google to get the key for this token: a temporary problem, not a bad token.
                throw $this->unavailable();
            }
            $signature = $this->b64($s);
            if ($cert === null || $signature === null || openssl_verify("$h.$p", $signature, $cert, OPENSSL_ALGO_SHA256) !== 1) {
                throw $this->invalid();
            }
        }

        $now = time();
        $ok = ($claims['aud'] ?? null) === $this->projectId
            && ($claims['iss'] ?? null) === 'https://securetoken.google.com/'.$this->projectId
            && is_string($claims['sub'] ?? null) && $claims['sub'] !== '' && strlen($claims['sub']) <= 128
            && is_int($claims['exp'] ?? null) && $claims['exp'] > $now - self::SKEW
            && is_int($claims['iat'] ?? null) && $claims['iat'] <= $now + self::SKEW
            && is_int($claims['auth_time'] ?? null) && $claims['auth_time'] <= $now + self::SKEW;

        if (! $ok) {
            throw $this->invalid();
        }

        return $claims;
    }

    /**
     * Downloads Google's current signing keys into the cache. The scheduler calls this every 30 minutes
     * (firebase:refresh-keys) so logins normally never wait for Google. Returns false if Google couldn't be reached.
     */
    public function refreshCerts(): bool
    {
        return $this->fetchCerts() !== null;
    }

    /** @return array<string, string> kid => PEM certificate, cached for as long as Google says. */
    private function certs(bool $refresh = false): array
    {
        if (! $refresh && is_array($cached = Cache::get(self::CACHE_KEY))) {
            return $cached;
        }
        if ($refresh && Cache::get(self::CACHE_KEY.'.refreshed')) {
            return $this->savedCerts(); // refetch at most once a minute for unknown kids
        }

        $fresh = $this->fetchCerts();
        if ($fresh !== null) {
            return $fresh;
        }
        // Google unreachable right now (for example a slow DNS lookup on the server): use the last keys we had.
        $saved = $this->savedCerts();
        if ($saved === []) {
            throw $this->unavailable();
        }

        return $saved;
    }

    /** @return array<string, string>|null */
    private function fetchCerts(): ?array
    {
        try {
            $res = Http::connectTimeout(8)->timeout(15)->retry(2, 500, throw: false)->get(self::CERTS_URL);
        } catch (Throwable $e) {
            report($e);
            $res = null;
        }
        Cache::put(self::CACHE_KEY.'.refreshed', true, 60);
        if ($res === null || ! $res->successful() || ! is_array($res->json())) {
            $this->fetchFailed = true;

            return null;
        }
        preg_match('/max-age=(\d+)/', (string) $res->header('Cache-Control'), $m);
        Cache::put(self::CACHE_KEY, $res->json(), max(60, min((int) ($m[1] ?? 3600), 86400)));
        // A longer-lived copy for when Google can't be reached. Old keys keep verifying tokens they signed.
        Cache::put(self::CACHE_KEY.'.saved', $res->json(), now()->addDays(7));

        return $res->json();
    }

    /** @return array<string, string> */
    private function savedCerts(): array
    {
        $c = Cache::get(self::CACHE_KEY) ?? Cache::get(self::CACHE_KEY.'.saved');

        return is_array($c) ? $c : [];
    }

    private function unavailable(): HttpException
    {
        return new HttpException(503, 'Login is busy right now. Please try again in a minute.');
    }

    private function json(string $part): array
    {
        $raw = $this->b64($part);
        $data = $raw === null ? null : json_decode($raw, true);
        if (! is_array($data)) {
            throw $this->invalid();
        }

        return $data;
    }

    private function b64(string $s): ?string
    {
        $raw = base64_decode(strtr($s, '-_', '+/').str_repeat('=', (4 - strlen($s) % 4) % 4), true);

        return $raw === false ? null : $raw;
    }

    private function invalid(string $message = 'Your login session is invalid or expired. Please request a new code.'): ValidationException
    {
        return ValidationException::withMessages(['id_token' => $message]);
    }
}
