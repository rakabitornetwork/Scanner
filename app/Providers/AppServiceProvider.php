<?php

namespace App\Providers;

use App\Services\Scanner\Http\DnsHostResolver;
use App\Services\Scanner\Http\HostResolver;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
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

        RateLimiter::for('login', fn (Request $request): array => [
            Limit::perMinute(5)->by(Str::transliterate(Str::lower($request->string('email')->toString()).'|'.$request->ip())),
            Limit::perMinute(30)->by($request->ip()),
        ]);

        RateLimiter::for('scanner-actions', fn (Request $request): Limit => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));
    }
}
