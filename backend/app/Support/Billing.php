<?php

namespace App\Support;

use App\Models\Setting;

/**
 * The launch switch for paid plans (admin setting `paid_plans_enabled`, off by default).
 * While it is off everything is free: contacts unlock without a count, owners get the best listing limits
 * any plan offers, and nothing can be bought.
 */
class Billing
{
    public static function paidPlansEnabled(): bool
    {
        return (bool) Setting::get('paid_plans_enabled', false);
    }
}
