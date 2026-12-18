<?php

namespace App\Providers;

use App\Services\Sms\LogSmsGateway;
use App\Services\Sms\Msg91SmsGateway;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\TwilioSmsGateway;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(\App\Services\Billing\PaymentGateway::class, fn () => new \App\Services\Billing\RazorpayGateway(
            config('rentmatch.razorpay.key_id'), config('rentmatch.razorpay.key_secret'), config('rentmatch.razorpay.webhook_secret'),
        ));

        $this->app->bind(\App\Services\Auth\FirebaseTokenVerifier::class, function ($app) {
            $cfg = config('rentmatch.auth.firebase');
            // Unsigned emulator tokens must never be accepted in production.
            $emulator = $app->isProduction() ? null : ($cfg['emulator_host'] ?: null);

            return new \App\Services\Auth\FirebaseTokenVerifier((string) $cfg['project_id'], $emulator);
        });

        $this->app->bind(SmsGateway::class, function () {
            $cfg = config('rentmatch.sms');

            return match ($cfg['driver']) {
                'log' => new LogSmsGateway,
                'msg91' => new Msg91SmsGateway((string) $cfg['msg91']['auth_key'], (string) $cfg['msg91']['template_id']),
                'twilio' => new TwilioSmsGateway((string) $cfg['twilio']['sid'], (string) $cfg['twilio']['token'], (string) $cfg['twilio']['from']),
                default => throw new InvalidArgumentException("Unknown SMS driver [{$cfg['driver']}]"),
            };
        });
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());

        // Super admins pass every permission check.
        Gate::before(fn ($user) => $user->hasRole('super_admin') ? true : null);

        RateLimiter::for('api', fn (Request $r) => Limit::perMinute(120)->by($r->user()?->id ?: $r->ip()));

        RateLimiter::for('otp', function (Request $r) {
            $otp = config('rentmatch.otp');

            return [
                Limit::perHour($otp['max_per_ip_per_hour'])->by('otp-ip:'.$r->ip()),
                Limit::perMinute(3)->by('otp-ip-min:'.$r->ip()),
            ];
        });

        RateLimiter::for('track', fn (Request $r) => Limit::perMinute(20)->by('track:'.$r->ip()));
        RateLimiter::for('engage', fn (Request $r) => Limit::perMinute(10)->by('engage:'.($r->user()?->id ?: $r->ip())));
        RateLimiter::for('messages', fn (Request $r) => Limit::perMinute(20)->by('msg:'.($r->user()?->id ?: $r->ip())));

        RateLimiter::for('payments', fn (Request $r) => Limit::perMinute(10)->by('pay:'.($r->user()?->id ?: $r->ip())));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(600)->by('wh:'.$r->ip()));

        RateLimiter::for('uploads', fn (Request $r) => Limit::perMinute(30)->by('up:'.($r->user()?->id ?: $r->ip())));

        RateLimiter::for('auth', function (Request $r) {
            $limits = [Limit::perMinute(10)->by('auth-ip:'.$r->ip())];
            // Per-number limit only when a number is sent. Firebase logins carry a token instead
            // (Firebase limits codes per number itself); a shared empty key would throttle everyone together.
            $phone = preg_replace('/\D/', '', (string) $r->input('phone'));
            if ($phone !== '') {
                $limits[] = Limit::perMinute(5)->by('auth-phone:'.$phone);
            }

            return $limits;
        });
    }
}
