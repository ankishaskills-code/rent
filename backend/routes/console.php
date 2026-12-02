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
