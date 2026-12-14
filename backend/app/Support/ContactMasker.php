<?php

namespace App\Support;

/**
 * Hides contact details typed into chat until the tenant has unlocked the listing, so the contact unlock can't be
 * skipped by sharing numbers in messages. Applied when a message is SHOWN (the stored text is unchanged), so the
 * full text appears as soon as the listing is unlocked.
 *
 * Catches: 10+ digit phone numbers written with spaces, dots, dashes, brackets, +91 or Devanagari digits; emails;
 * web/WhatsApp/Telegram links and bare domains; "@handles"; numbers spelled out in English, Hinglish or Hindi words
 * ("nine eight three…", "nau aath teen…"). maskSplit() also catches a number sent in pieces over several messages.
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

        return self::maskLookalikes(self::maskSpelled(self::maskPhones($text)));
    }

    /**
     * Numbers with letters in place of digits: "9839O99630" (letter O for zero), "98390 996l0" (l for one).
     * Needs at least 7 real digits, so words and prices are left alone.
     */
    private static function maskLookalikes(string $text): string
    {
        return preg_replace_callback('/(?<![\p{L}\d])[0-9oOIl](?:[\s.\-]{0,2}[0-9oOIl]){9,13}(?![\p{L}\d])/u', function ($m) {
            return preg_match_all('/\d/', $m[0]) >= 7 ? self::MASK : $m[0];
        }, $text) ?? $text;
    }

    /** Digit words: English, Hinglish (Roman Hindi) and Hindi. */
    private const DIGIT_WORDS = 'zero|oh|one|two|three|four|five|six|seven|eight|nine|double|triple|'
        .'shunya|sunya|ek|do|teen|tin|char|chaar|paanch|panch|chhe|chhah|chah|che|saat|sat|aath|ath|nau|'
        .'शून्य|एक|दो|तीन|चार|पांच|पाँच|छह|छः|सात|आठ|नौ';

    /**
     * Ten or more digits written as words (mixed with digits is fine): "nine eight 3 nine...". "double"/"triple"
     * count as the digits they repeat. Short phrases like "do bedroom" are far below 10 and are kept.
     */
    private static function maskSpelled(string $text): string
    {
        $token = '(?:\d|[\x{0966}-\x{096F}]|(?<![\p{L}])(?:'.self::DIGIT_WORDS.')(?![\p{L}]))';
        return preg_replace_callback('/'.$token.'(?:[\s,.\-]{0,3}'.$token.'){6,}/iu', function ($m) {
            $count = 0;
            preg_match_all('/\d|[\x{0966}-\x{096F}]|\p{L}+/u', $m[0], $parts);
            foreach ($parts[0] as $p) {
                $p = mb_strtolower($p);
                $count += $p === 'double' ? 1 : ($p === 'triple' ? 2 : 1);
            }

            return $count >= 10 ? self::MASK : $m[0];
        }, $text) ?? $text;
    }

    /**
     * Masks one person's run of messages together, so a number sent in pieces ("98390", then "12345") is caught.
     * Only short, mostly-number messages are joined, so "Rent 8500" + "Deposit 17000" stays readable.
     *
     * @param  list<string>  $bodies  consecutive messages from the same sender, oldest first
     * @return list<string> the same messages, masked
     */
    public static function maskSplit(array $bodies): array
    {
        $out = array_map(fn ($b) => self::mask($b), $bodies);
        $isPiece = function (string $b): bool {
            $chars = preg_replace('/\s+/u', '', $b);
            $digits = preg_match_all('/[\d\x{0966}-\x{096F}]/u', $b);

            return $digits >= 2 && mb_strlen($chars) <= 40 && $digits * 2 >= mb_strlen($chars);
        };
        $run = [];
        $flush = function () use (&$run, &$out) {
            if (count($run) > 1) {
                $joined = implode('', array_map(fn ($i) => preg_replace('/[^\d\x{0966}-\x{096F}]/u', '', $out[$i]), $run));
                if (preg_match('/[6-9६-९][\d\x{0966}-\x{096F}]{9}/u', $joined)) {
                    foreach ($run as $i) {
                        $out[$i] = preg_replace('/[\d\x{0966}-\x{096F}]+/u', self::MASK, $out[$i]) ?? $out[$i];
                    }
                }
            }
            $run = [];
        };
        foreach ($bodies as $i => $b) {
            $isPiece($out[$i]) ? $run[] = $i : $flush();
        }
        $flush();

        return $out;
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
