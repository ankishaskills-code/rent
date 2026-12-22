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

Illuminate\Support\Facades\Artisan::command('listings:nudge-drafts', function (App\Services\Listings\DraftNudger $n) {
    $r = $n->run();
    $this->info("Submitted {$r['submitted']} complete draft(s) ({$r['live']} live), reminded {$r['reminded']} owner(s).");
})->purpose('Submit complete drafts left for a day; remind owners what is missing in the rest');

Illuminate\Support\Facades\Schedule::command('listings:nudge-drafts')->dailyAt('11:15')->withoutOverlapping();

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

// Keep Google's Firebase signing keys in the cache so phone logins never wait for (or fail on) a download.
Illuminate\Support\Facades\Artisan::command('firebase:refresh-keys', function () {
    if (config('rentmatch.auth.phone_provider') !== 'firebase') {
        $this->info('Phone login does not use Firebase; nothing to do.');

        return;
    }
    $ok = app(App\Services\Auth\FirebaseTokenVerifier::class)->refreshCerts();
    $ok ? $this->info('Firebase signing keys refreshed.') : $this->error('Could not reach Google; keeping the saved keys.');
})->purpose('Download Firebase signing keys ahead of time');

Illuminate\Support\Facades\Schedule::command('firebase:refresh-keys')->everyThirtyMinutes()->withoutOverlapping();

// Remove expired / long-unused API tokens.
Illuminate\Support\Facades\Schedule::command('sanctum:prune-expired --hours=24')->daily();
