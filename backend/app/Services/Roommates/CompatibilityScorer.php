<?php

namespace App\Services\Roommates;

use App\Models\RoommateProfile;

/**
 * Rule-based compatibility score (0–100) between two roommate profiles, with human-readable reasons.
 * Weights: budget 30 · locality 20 · move-in 15 · sharing 10 · lifestyle 25.
 * It indicates overlap in stated preferences only — not a guarantee of personal compatibility or safety.
 */
class CompatibilityScorer
{
    public const DISCLAIMER = 'Scores compare stated preferences only. They do not guarantee compatibility or safety — meet in a public place and verify details before moving in.';

    public const EXAM_NAMES = ['ssc' => 'SSC', 'upsc' => 'UPSC', 'state_pcs' => 'State PCS', 'up_police' => 'UP Police', 'railway' => 'Railway',
        'bank' => 'Bank', 'neet' => 'NEET', 'jee' => 'JEE', 'tet' => 'TET/CTET', 'army' => 'Army/Agniveer'];

    /** @return array{score:int, breakdown:array<string,int>, reasons:list<string>, cautions:list<string>} */
    public function score(RoommateProfile $a, RoommateProfile $b): array
    {
        $reasons = [];
        $cautions = [];
        $parts = [
            'budget' => $this->budget($a, $b, $reasons, $cautions),
            'locality' => $this->locality($a, $b, $reasons, $cautions),
            'move_in' => $this->moveIn($a, $b, $reasons, $cautions),
            'sharing' => $this->sharing($a, $b, $reasons, $cautions),
            'lifestyle' => $this->lifestyle($a, $b, $reasons, $cautions),
        ];
        // Same exam preparation: no extra points, but worth saying first.
        $exams = array_diff(array_intersect($a->exams ?? [], $b->exams ?? []), ['other']);
        if ($exams) {
            array_unshift($reasons, 'Both preparing for '.implode(', ', array_map(fn ($e) => self::EXAM_NAMES[$e] ?? $e, array_slice($exams, 0, 2))));
        }

        return [
            'score' => (int) round(array_sum($parts)),
            'breakdown' => array_map(fn ($v) => (int) round($v), $parts),
            'reasons' => $reasons,
            'cautions' => $cautions,
        ];
    }

    private function budget(RoommateProfile $a, RoommateProfile $b, array &$r, array &$c): float
    {
        $lo = max($a->budget_min, $b->budget_min);
        $hi = min($a->budget_max, $b->budget_max);
        if ($hi >= $lo) {
            $narrowest = max(1, min($a->budget_max - $a->budget_min, $b->budget_max - $b->budget_min));
            $ratio = min(1, max(($hi - $lo) / $narrowest, 0.5)); // any overlap earns at least half
            $r[] = 'Budgets overlap (₹'.number_format($lo / 100).'–₹'.number_format($hi / 100).')';

            return 30 * $ratio;
        }
        $gap = $lo - $hi;
        if ($gap <= 0.15 * max($a->budget_max, $b->budget_max)) {
            $c[] = 'Budgets are close but don\'t overlap';

            return 10;
        }
        $c[] = 'Budgets are far apart';

        return 0;
    }

    private function locality(RoommateProfile $a, RoommateProfile $b, array &$r, array &$c): float
    {
        $la = $a->localities->pluck('name', 'id');
        $lb = $b->localities->pluck('name', 'id');
        if ($la->isEmpty() || $lb->isEmpty()) {
            $r[] = 'Open to any locality';

            return 10;
        }
        $shared = $la->intersectByKeys($lb);
        if ($shared->isNotEmpty()) {
            $r[] = 'Both prefer '.$shared->take(2)->implode(', ');

            return 20;
        }
        $c[] = 'Different preferred localities';

        return 0;
    }

    private function moveIn(RoommateProfile $a, RoommateProfile $b, array &$r, array &$c): float
    {
        if (in_array('flexible', [$a->move_in_when, $b->move_in_when], true)) {
            $r[] = 'Flexible on move-in time';

            return 12;
        }
        $days = abs($a->moveInFrom()->diffInDays($b->moveInFrom()));
        if ($days <= 15) {
            $r[] = 'Move-in dates match';

            return 15;
        }
        if ($days <= 30) {
            $r[] = 'Move-in dates within a month';

            return 10;
        }
        if ($days <= 60) {
            return 5;
        }
        $c[] = 'Move-in dates are '.(int) round($days / 30).' months apart';

        return 0;
    }

    private function sharing(RoommateProfile $a, RoommateProfile $b, array &$r, array &$c): float
    {
        if ($a->sharing_pref === $b->sharing_pref || in_array('any', [$a->sharing_pref, $b->sharing_pref], true)) {
            return 10;
        }
        $c[] = 'One prefers a private room, the other is fine sharing';

        return 0;
    }

    private function lifestyle(RoommateProfile $a, RoommateProfile $b, array &$r, array &$c): float
    {
        $pa = $a->preferences;
        $pb = $b->preferences;
        if (! $pa || ! $pb) {
            return 12.5; // neutral when lifestyle not filled
        }
        $s = 0.0;

        // Food (7)
        $foods = [$pa->food, $pb->food];
        if ($pa->food === $pb->food || in_array('any', $foods, true)) {
            $s += 7;
            if ($pa->food === 'veg' && $pb->food === 'veg') {
                $r[] = 'Both vegetarian';
            }
        } elseif (in_array('veg', $foods, true) && in_array('eggetarian', $foods, true)) {
            $s += 4;
        } else {
            $c[] = 'Different food habits';
        }

        // Smoking (6)
        $sm = [$pa->smoking, $pb->smoking];
        if ($pa->smoking === $pb->smoking) {
            $s += 6;
            if ($pa->smoking === 'no') {
                $r[] = 'Both non-smokers';
            }
        } elseif (in_array('no', $sm, true) && in_array('outside', $sm, true)) {
            $s += 3;
        } else {
            $c[] = 'Smoking habits differ';
        }

        // Sleep (5)
        if ($pa->sleep_schedule === $pb->sleep_schedule || in_array('flexible', [$pa->sleep_schedule, $pb->sleep_schedule], true)) {
            $s += 5;
            if ($pa->sleep_schedule === $pb->sleep_schedule && $pa->sleep_schedule !== 'flexible') {
                $r[] = 'Similar sleep schedule';
            }
        } else {
            $c[] = 'Different sleep schedules';
        }

        // Cleanliness (4)
        $diff = abs($pa->cleanliness - $pb->cleanliness);
        $s += match (true) { $diff <= 1 => 4, $diff === 2 => 2, default => 0 };
        if ($diff >= 3) {
            $c[] = 'Different cleanliness standards';
        }

        // Guests (3)
        $order = ['rarely' => 0, 'sometimes' => 1, 'often' => 2];
        $g = abs($order[$pa->guests] - $order[$pb->guests]);
        $s += match ($g) { 0 => 3, 1 => 1.5, default => 0 };

        return $s;
    }
}
