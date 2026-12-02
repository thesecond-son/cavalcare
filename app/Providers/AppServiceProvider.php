<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Filament\Facades\Filament;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // SMS driver (config/sms.php): "log" (no delivery) or "termii".
        $this->app->bind(\App\Services\Sms\SmsSender::class, function () {
            return match (config('sms.driver')) {
                'termii' => new \App\Services\Sms\TermiiSmsSender(),
                default  => new \App\Services\Sms\LogSmsSender(),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // ── App API rate limits (backend spec, section 6.5) ──────────────
        $identity = fn ($request) => sha1(strtolower(trim((string) ($request->input('email') ?: $request->input('phone')))));

        \Illuminate\Support\Facades\RateLimiter::for('otp-send', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 3)->by('otp-send:' . $identity($request)),
            \Illuminate\Cache\RateLimiting\Limit::perHour(20)->by('otp-send-ip:' . $request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('otp-verify', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('otp-verify:' . $identity($request)),
            \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('otp-verify-ip:' . $request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('website-code', fn ($request) => [
            \Illuminate\Cache\RateLimiting\Limit::perHour(10)->by('website-code:' . $identity($request)),
            \Illuminate\Cache\RateLimiting\Limit::perMinutes(10, 10)->by('website-code-ip:' . $request->ip()),
        ]);
        \Illuminate\Support\Facades\RateLimiter::for('api-user', fn ($request) =>
            \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by('api-user:' . ($request->user()?->id ?: $request->ip()))
        );

        // API docs (/docs/api) for the app developers: local and staging only, never production.
        \Illuminate\Support\Facades\Gate::define('viewApiDocs', fn ($user = null) => app()->environment(['local', 'staging']));

        // Caval OS: super admins and the existing "admin" role pass every permission check.
        \Illuminate\Support\Facades\Gate::before(function ($user, string $ability) {
            return $user->hasAnyRole(\App\Support\AdminOs\OsRoles::fullAccess()) ? true : null;
        });

        // Caval OS sidebar: paid bookings still waiting for the intake form.
        \Illuminate\Support\Facades\View::composer('adminos.layout', function ($view) {
            $count = \App\Models\PreBooking::where('status', \App\PreBookingStatus::PAID)->count();
            $view->with('navAwaiting', $count ?: null);

            // Caregiver credentials uploaded and waiting for a compliance review.
            $creds = \App\Models\Care\Credential::where('status', 'in_progress')->count();
            $view->with('navCredentials', $creds ?: null);

            // Paid app bookings still looking for a caregiver.
            $matching = \App\Models\Care\CareBooking::where('status', 'matching')->count();
            $view->with('navMatching', $matching ?: null);

            // Open concerns, disputed check-ins and unacknowledged safety alerts.
            $attention = \App\Models\Care\Concern::whereNull('resolved_at')->count()
                + \App\Models\Care\VisitCheckIn::where('disputed', true)->whereNull('resolved_at')->count()
                + \App\Models\Care\SafetyAlert::whereNull('acknowledged_at')->count();
            $view->with('navConcerns', $attention ?: null);
        });

        // FilamentAsset::register([
        //     asset('css/app.css'),
        // ], panel: 'admin');
    }
}
