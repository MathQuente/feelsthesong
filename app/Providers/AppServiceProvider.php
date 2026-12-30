<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        $perIp = fn (int $attempts) => fn (Request $request) => Limit::perMinute($attempts)->by((string) $request->ip());
        // The search runs on a debounced keystroke, so it gets far more room than the rest.
        RateLimiter::for('search', $perIp(240));
        RateLimiter::for('infinite-next', $perIp(30));
        RateLimiter::for('judge', $perIp(60));
        // A round ends once, so this is far more than one address needs.
        RateLimiter::for('result', $perIp(20));
        RateLimiter::for('rooms-list', $perIp(120));
        RateLimiter::for('rooms-action', $perIp(30));

        // The form is anonymous, so two limits: a burst, and what one person could reasonably ask in a day.
        RateLimiter::for('song-request', fn (Request $request) => [
            Limit::perMinute(10)->by('minute:'.$request->ip()),
            Limit::perDay(20)->by('day:'.$request->ip())
                ->response(fn () => response()->json(['errors' => ['limit' => ['Você já enviou muitos pedidos hoje. Tente amanhã.']]], 429)),
        ]);

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
