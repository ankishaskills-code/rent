<?php

namespace App\Support;

/**
 * Hides contact details typed into chat until the tenant has unlocked the listing, so the contact unlock can't be
 * skipped by sharing numbers in messages. Applied when a message is SHOWN (the stored text is unchanged), so the
 * full text appears as soon as the listing is unlocked.
 *
 * Catches: 10+ digit phone numbers written with spaces, dots, dashes, brackets, +91 or Devanagari digits; emails;
 * web/WhatsApp/Telegram links and bare domains; "@handles". Numbers spelled out in words are not caught.
 */
class ContactMasker
{
    public const MASK = '•••••';

    public const NOTE = 'Contact details are hidden until the tenant unlocks this listing.';

    private const PATTERNS = [
        // emails (before links so "a@b.com" isn't half-matched as a domain)
        '/[\p{L}\p{N}._%+\-]+\s*(?:@|\(at\)|\[at\])\s*[\p{L}\p{N}.\-]+\s*(?:\.|\(dot\)|\[dot\])\s*[a-z]{2,}/iu',
        // links and bare domains: http(s)://…, www.…, wa.me/…, t.me/…, something.com/in/…
        '/\b(?:https?:\/\/|www\.)\S+/iu',
        '/\b(?:wa\.me|t\.me|telegram\.me|instagram\.com|facebook\.com|fb\.com)\/?\S*/iu',
        '/\b[a-z0-9\-]+\.(?:com|in|net|org|co|me|io|info|biz|xyz|app|link)\b(?:\/\S*)?/iu',
        // @handles (instagram / telegram)
        '/(?<![\p{L}\p{N}])@[a-z0-9_.]{3,}/iu',
    ];

    public static function mask(string $text): string
    {
        foreach (self::PATTERNS as $re) {
            $text = preg_replace($re, self::MASK, $text) ?? $text;
        }

        return self::maskPhones($text);
    }

    public static function containsContact(string $text): bool
    {
        return self::mask($text) !== $text;
    }

    /**
     * A run of digits (ASCII or Devanagari) separated only by spaces, dots, dashes or brackets, with 10 or more
     * digits in total, is a phone number (Indian mobiles and landlines with STD code). Rents, dates and
     * "8500 17000" (9 digits) are kept.
     */
    private static function maskPhones(string $text): string
    {
        return preg_replace_callback('/\+?[\d\x{0966}-\x{096F}](?:[\s.\-()]{0,3}[\d\x{0966}-\x{096F}]){9,}/u', function ($m) {
            $digits = preg_match_all('/[\d\x{0966}-\x{096F}]/u', $m[0]);

            return $digits >= 10 ? self::MASK : $m[0];
        }, $text) ?? $text;
    }
}
