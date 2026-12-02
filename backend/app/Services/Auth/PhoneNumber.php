<?php

namespace App\Services\Auth;

class PhoneNumber
{
    /** Normalise Indian mobile numbers to 91XXXXXXXXXX. Returns null when invalid. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input);

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) ? '91'.$digits : null;
    }
}
