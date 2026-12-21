<?php

namespace App\Providers;

use App\Services\IdempotencyVault;
use App\Services\IdempotentCreation;
use App\Services\VoiceGenerator;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(VoiceGenerator::class, fn () => VoiceGenerator::fromConfig());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureRateLimiting();
    }

    /**
     * Per-IP limits. Creating is the strict one: from CP8 each created howler costs a voice generation, so this limit
     * also caps the spend. The numbers are deliberately plain; they can move without touching the code that uses them.
     */
    private function configureRateLimiting(): void
    {
        $perIp = fn (Request $request): string => (string) $request->ip();

        RateLimiter::for('create-howler', function (Request $request) use ($perIp) {
            // A retry of an attempt that was already counted (its stored answer, or "still creating") is not a new howler:
            // it must not spend the creation quota, or a slow voice would turn the browser's polling into a 429 and a lost link.
            // It has its own, generous, limit so it cannot be used to hammer the server. A new or rotated key is not a retry.
            if ($this->isRetryOfKnownAttempt($request)) {
                return Limit::perMinute(config('howler.limits.replay_per_minute'))->by($perIp($request).':retry');
            }

            return [
                Limit::perMinute(config('howler.limits.create_per_minute'))->by($perIp($request)),
                Limit::perDay(config('howler.limits.create_per_day'))->by($perIp($request)),
            ];
        });

        // Opening and checking are cheap, but guessing tokens must not be free either.
        RateLimiter::for('howler-access', fn (Request $request) => Limit::perMinute(config('howler.limits.access_per_minute'))->by($perIp($request)));

        RateLimiter::for('report-howler', fn (Request $request) => Limit::perMinute(config('howler.limits.report_per_minute'))->by($perIp($request)));
    }

    /** True when the request carries an Idempotency-Key and payload that match an attempt the server already counted. */
    private function isRetryOfKnownAttempt(Request $request): bool
    {
        $key = $request->header('Idempotency-Key');
        $message = $request->input('message');
        if (! is_string($key) || preg_match('/^[A-Za-z0-9_-]{16,80}$/', $key) !== 1 || ! is_string($message)) {
            return false;
        }
        $recipient = $request->input('recipient_name');

        try {
            return app(IdempotentCreation::class)->isRetryOfKnownAttempt($key, IdempotencyVault::payloadHash($key, $message, is_string($recipient) ? $recipient : null));
        } catch (\Throwable) {
            return false; // when in doubt it is a creation, and it counts
        }
    }
}
