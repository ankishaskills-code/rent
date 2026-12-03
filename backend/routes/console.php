<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Illuminate\Support\Facades\Artisan::command('listings:expire', function (App\Services\Listings\ListingService $listings) {
    $this->info('Expired '.$listings->expireDue().' listing(s).');
})->purpose('Mark active listings past their validity as expired');

Illuminate\Support\Facades\Schedule::command('listings:expire')->hourly()->withoutOverlapping();

Illuminate\Support\Facades\Artisan::command('users:purge-deleted', function (App\Services\Admin\AccountService $accounts) {
    $days = (int) App\Models\Setting::get('account_deletion_grace_days', 30);
    $n = 0;
    App\Models\User::where('status', 'deletion_requested')->where('deletion_requested_at', '<=', now()->subDays($days))
        ->each(function ($u) use ($accounts, &$n) { $accounts->purge($u); $n++; });
    $this->info("Purged {$n} account(s).");
})->purpose('Anonymise accounts whose deletion grace period has passed');

Illuminate\Support\Facades\Artisan::command('verifications:expire', function (App\Services\Admin\VerificationService $v) {
    $this->info('Expired '.$v->expireDue().' verification(s).');
})->purpose('Expire verified badges past their validity');

Illuminate\Support\Facades\Schedule::command('users:purge-deleted')->dailyAt('03:10');
Illuminate\Support\Facades\Schedule::command('verifications:expire')->dailyAt('03:20');

Illuminate\Support\Facades\Artisan::command('billing:housekeeping', function (App\Services\Billing\BillingService $billing) {
    $r = $billing->runHousekeeping();
    $this->info("Expired {$r['expired']}, reminded {$r['reminded']}, abandoned {$r['abandoned']}.");
})->purpose('Expire subscriptions, refresh listing badges, send renewal reminders, close abandoned orders');

Illuminate\Support\Facades\Schedule::command('billing:housekeeping')->everyFifteenMinutes()->withoutOverlapping();

// Remove expired / long-unused API tokens.
Illuminate\Support\Facades\Schedule::command('sanctum:prune-expired --hours=24')->daily();
