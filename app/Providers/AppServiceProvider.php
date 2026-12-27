<?php

namespace App\Providers;

use App\Services\Scanner\Http\DnsHostResolver;
use App\Services\Scanner\Http\HostResolver;
use App\Services\Scanner\LabMode;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\View\View as ViewContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(HostResolver::class, DnsHostResolver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        Password::defaults(fn (): Password => Password::min(12)->letters()->mixedCase()->numbers());

        View::composer(['components.layout', 'targets.form'], function (ViewContract $view): void {
            $view->with('isLabModeEnabled', $this->app->make(LabMode::class)->isEnabled());
        });

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip())),
            Limit::perMinute(30)->by($request->ip()),
        ]);

        RateLimiter::for('quick-check', function (Request $request): array {
            $tooMany = fn (): RedirectResponse => redirect()->route('quick-check.create')->withInput()
                ->with('error', 'Batas pemeriksaan tercapai. Coba lagi nanti.');

            return [
                Limit::perMinute(config('scanner.quick_check.per_minute'))->by('minute|'.$request->ip())->response($tooMany),
                Limit::perHour(config('scanner.quick_check.per_hour'))->by('hour|'.$request->ip())->response($tooMany),
                Limit::perHour(config('scanner.quick_check.global_per_hour'))->by('everyone')->response($tooMany),
            ];
        });

        RateLimiter::for('scanner-actions', fn (Request $request): Limit => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
    }
}
