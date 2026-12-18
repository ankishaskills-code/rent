<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use App\Support\ContactMasker;
use Closure;

class RoommateProfile extends Model
{
    use SoftDeletes;

    protected $fillable = ['display_name', 'age', 'gender', 'looking_for_gender', 'occupation', 'occupation_type',
        'city_id', 'budget_min', 'budget_max', 'move_in_date', 'move_in_when', 'sharing_pref', 'has_room', 'property_id', 'intro', 'is_visible',
        'qualification', 'qualification_subject', 'activities', 'course', 'college', 'exams', 'exam_other', 'coaching',
        'home_state', 'home_district', 'home_village'];

    /**
     * Roommate matching is free and shares numbers once both accept, so it is only for people looking for a
     * place. Owners, PG owners and agents can't use it — tenants reach them through a listing (paid unlock).
     */
    public const LISTER_ROLES = ['owner', 'pg_owner', 'agent'];

    public const OWNERS_NOT_ALLOWED = 'Roommate matching is only for people looking for a place to stay. Property owners, PG owners and agents can\'t use it — tenants contact you through your listing.';

    public static function isLister(?User $user): bool
    {
        return $user !== null && $user->hasAnyRole(self::LISTER_ROLES);
    }

    public const MOVE_IN_CHOICES = ['now' => 0, '15_days' => 15, 'next_month' => 30, '2_3_months' => 75, 'flexible' => 30];

    public const QUALIFICATIONS = ['10th', '12th', 'diploma', 'iti', 'graduate', 'post_graduate', 'professional', 'other'];

    public const ACTIVITIES = ['studying', 'preparing', 'working', 'job_seeking'];

    public const EXAMS = ['ssc', 'upsc', 'state_pcs', 'up_police', 'railway', 'bank', 'neet', 'jee', 'tet', 'army', 'other'];

    protected function casts(): array
    {
        return ['move_in_date' => 'date', 'has_room' => 'boolean', 'is_visible' => 'boolean', 'activities' => 'array', 'exams' => 'array',
            'budget_min' => 'integer', 'budget_max' => 'integer'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }

    public function preferences(): HasOne
    {
        return $this->hasOne(RoommatePreference::class);
    }

    public function localities(): BelongsToMany
    {
        return $this->belongsToMany(Locality::class, 'roommate_preferred_localities');
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function scopeDiscoverable(Builder $q): Builder
    {
        return $q->where('is_visible', true)->where('status', 'active')
            ->whereHas('user', fn ($u) => $u->where('status', User::STATUS_ACTIVE)->where('profile_hidden', false))
            ->whereDoesntHave('user.roles', fn ($r) => $r->whereIn('name', self::LISTER_ROLES));
    }

    /** Move-in date, never earlier than today (a past date means "ready now"). */
    public function moveInFrom(): \Illuminate\Support\Carbon
    {
        return $this->move_in_date->isPast() ? today() : $this->move_in_date->copy();
    }

    /** Plain-words move-in, worked out from the date so it stays true as time passes. */
    public function moveInLabel(): string
    {
        if ($this->move_in_when === 'flexible') {
            return 'flexible';
        }
        $days = today()->diffInDays($this->moveInFrom());

        return match (true) {
            $days <= 7 => 'now',
            $days <= 22 => '15_days',
            $days <= 50 => 'next_month',
            default => '2_3_months',
        };
    }

    /** Age shown to others as a band, never the exact age. */
    public function ageBand(): string
    {
        return match (true) {
            $this->age < 22 => '18–21',
            $this->age < 26 => '22–25',
            $this->age < 31 => '26–30',
            $this->age < 36 => '31–35',
            $this->age < 46 => '36–45',
            default => '46+',
        };
    }

    public const NO_CONTACT = 'Please don\'t write a phone number, email or link here. Your number is shared automatically once they accept your request.';

    /** Validation rule: free text must not carry a phone number, email, link or @handle (see ContactMasker). */
    public static function noContactRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) {
            if (is_string($value) && ContactMasker::containsContact($value)) {
                $fail(self::NO_CONTACT);
            }
        };
    }
}
