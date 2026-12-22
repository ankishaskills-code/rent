<?php

namespace App\Services\Listings;

use App\Models\Property;
use App\Notifications\ActivityNotification;
use Illuminate\Validation\ValidationException;

/**
 * Listings left as a draft: once a day, a draft the owner has not touched for a day is submitted for them
 * if it is complete (it goes live, or to review, exactly as if they had tapped Submit). If something is
 * missing, the owner is told what — at most 3 times (after 1, 3 and 7 days), so nobody is nagged.
 * Owners who are suspended, deleting their account or have hidden their profile are left alone.
 */
class DraftNudger
{
    /** Days after the last edit (or last reminder) before reminder 1, 2 and 3. */
    public const GAPS = [1, 2, 4];

    public function __construct(private ListingService $listings) {}

    /** @return array{submitted:int, live:int, reminded:int} */
    public function run(): array
    {
        $out = ['submitted' => 0, 'live' => 0, 'reminded' => 0];
        Property::where('status', Property::DRAFT)
            ->where('updated_at', '<=', now()->subDay())
            ->whereHas('owner', fn ($q) => $q->where('status', 'active')->where('profile_hidden', false))
            ->with(['owner', 'category'])
            ->orderBy('id')
            ->each(function (Property $p) use (&$out) {
                try {
                    $this->listings->submit($p);
                } catch (ValidationException $e) {
                    if ($this->remind($p, $e->errors())) {
                        $out['reminded']++;
                    }

                    return;
                }
                $out['submitted']++;
                $live = $p->status === Property::ACTIVE;
                $live && $out['live']++;
                $p->owner->notify(new ActivityNotification('listing_reminder',
                    $live ? 'आपकी लिस्टिंग अब लाइव है' : 'आपकी लिस्टिंग जाँच के लिए भेज दी गई',
                    $live
                        ? "\"{$p->title}\" पूरी भरी थी, इसलिए हमने इसे लाइव कर दिया। अब किरायेदार इसे देख सकते हैं।"
                        : "\"{$p->title}\" पूरी भरी थी, इसलिए हमने इसे जाँच के लिए भेज दिया। मंज़ूरी के बाद यह लाइव हो जाएगी।",
                    ['link' => '/owner/listings']));
            });

        return $out;
    }

    /** @param array<string, string[]> $errors */
    private function remind(Property $p, array $errors): bool
    {
        $sent = (int) $p->draft_reminders;
        if ($sent >= count(self::GAPS)) {
            return false;
        }
        $since = $p->draft_reminded_at && $p->draft_reminded_at->gt($p->updated_at) ? $p->draft_reminded_at : $p->updated_at;
        if ($since->gt(now()->subDays(self::GAPS[$sent]))) {
            return false;
        }

        $p->owner->notify(new ActivityNotification('listing_reminder',
            'आपकी लिस्टिंग अभी अधूरी है',
            "\"{$p->title}\" अभी लाइव नहीं है। ".$this->missing($errors).' "मेरी लिस्टिंग" में जाकर इसे पूरा करें और "जाँच के लिए भेजें" दबाएँ।',
            ['link' => '/owner/listings']));
        // Not a user edit: keep updated_at as is so "untouched for a day" keeps meaning the owner's last edit.
        $p->timestamps = false;
        $p->forceFill(['draft_reminders' => $sent + 1, 'draft_reminded_at' => now()])->save();
        $p->timestamps = true;

        return true;
    }

    /** The missing parts in plain Hindi. */
    private function missing(array $errors): string
    {
        if (isset($errors['plan'])) {
            return 'आपकी मुफ़्त लिस्टिंग की सीमा पूरी है — किसी पुरानी लिस्टिंग को "किराये पर चला गया" या रोक कर इसे डालें।';
        }
        $names = ['photos' => 'कम से कम 1 फ़ोटो', 'description' => 'विवरण (कम से कम 30 अक्षर)', 'rent' => 'किराया / कीमत',
            'available_from' => 'कब से खाली है', 'rooms' => 'कमरे और बेड की जानकारी', 'title' => 'शीर्षक'];
        $parts = collect(array_keys($errors))->map(fn ($k) => $names[$k] ?? null)->filter()->values();
        if ($parts->isEmpty()) {
            return 'कुछ ज़रूरी जानकारी बाकी है।';
        }

        return 'बाकी है: '.$parts->join(', ', ' और ').'।';
    }
}
