<?php

namespace App\Providers;

use App\Repositories\AnimeDataRepository;
use App\Repositories\DataMiningRepository;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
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
        $this->app->scoped(AnimeDataRepository::class);
        $this->app->scoped(DataMiningRepository::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventLazyLoading(! app()->isProduction());

        RateLimiter::for('anime-search', function (Request $request): Limit {
            return Limit::perMinute(120)->by($request->ip());
        });

        RateLimiter::for('anime-external-search', function (Request $request): array {
            return [
                Limit::perMinute(15)->by($request->ip()),
                Limit::perMinute(45)->by('jikan-global'),
            ];
        });

        RateLimiter::for('anime-recommendations', function (Request $request): Limit {
            return Limit::perMinute(60)->by($request->ip());
        });
    }
}
