<?php

namespace App\Services\Auth;

use App\Exceptions\OtpException;
use App\Models\OtpCode;
use App\Services\Sms\SmsGateway;
use Illuminate\Support\Facades\DB;

class OtpService
{
    public const PURPOSES = ['auth', 'reset_password'];

    public function __construct(private SmsGateway $sms) {}

    public function send(string $phone, string $purpose, ?string $ip = null): void
    {
        $cfg = config('rentmatch.otp');

        $latest = OtpCode::where('phone', $phone)->where('purpose', $purpose)->latest('id')->first();
        if ($latest && $latest->created_at->diffInSeconds(now()) < $cfg['resend_seconds']) {
            $wait = $cfg['resend_seconds'] - (int) $latest->created_at->diffInSeconds(now());
            throw new OtpException('Please wait before requesting another OTP.', 429, max($wait, 1));
        }

        $sentLastHour = OtpCode::where('phone', $phone)->where('created_at', '>=', now()->subHour())->count();
        if ($sentLastHour >= $cfg['max_per_phone_per_hour']) {
            throw new OtpException('Too many OTP requests for this number. Try again later.', 429, 3600);
        }

        $code = $this->generate($cfg['length']);

        DB::transaction(function () use ($phone, $purpose, $code, $cfg, $ip) {
            // Invalidate any previous unused codes for the same purpose.
            OtpCode::where('phone', $phone)->where('purpose', $purpose)->whereNull('consumed_at')
                ->update(['consumed_at' => now()]);

            OtpCode::create([
                'phone' => $phone,
                'purpose' => $purpose,
                'code_hash' => $this->hash($phone, $code),
                'expires_at' => now()->addMinutes($cfg['ttl_minutes']),
                'ip' => $ip,
            ]);
        });

        $this->sms->sendOtp($phone, $code);
    }

    /** Validates and consumes the OTP. Throws OtpException on any failure. */
    public function verify(string $phone, string $purpose, string $code): void
    {
        $max = config('rentmatch.otp.max_attempts');

        // Decide inside the transaction, throw outside it so the attempt counter is committed.
        $result = DB::transaction(function () use ($phone, $purpose, $code, $max) {
            $otp = OtpCode::where('phone', $phone)->where('purpose', $purpose)
                ->whereNull('consumed_at')->latest('id')->lockForUpdate()->first();

            if (! $otp || $otp->expires_at->isPast()) {
                return ['expired'];
            }
            if ($otp->attempts >= $max) {
                return ['locked'];
            }
            if (! hash_equals($otp->code_hash, $this->hash($phone, $code))) {
                $otp->increment('attempts');

                return ['wrong', $max - $otp->attempts];
            }

            $otp->update(['consumed_at' => now()]);

            return ['ok'];
        });

        match ($result[0]) {
            'ok' => null,
            'expired' => throw new OtpException('OTP expired or not found. Please request a new one.'),
            'locked' => throw new OtpException('Too many incorrect attempts. Please request a new OTP.', 429),
            'wrong' => throw new OtpException($result[1] > 0
                ? "Incorrect OTP. {$result[1]} attempt(s) left."
                : 'Too many incorrect attempts. Please request a new OTP.'),
        };
    }

    private function generate(int $length): string
    {
        return str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
    }

    private function hash(string $phone, string $code): string
    {
        return hash_hmac('sha256', $phone.'|'.$code, config('app.key'));
    }
}
