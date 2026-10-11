<?php

namespace App\Providers;

use App\Services\Settings\BusinessSettings;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($publicPath = config('business.public_path')) {
            $absolute = str_starts_with($publicPath, '/')
                || preg_match('~^[A-Za-z]:[\\\\/]~', $publicPath);
            $this->app->usePublicPath($absolute ? $publicPath : $this->app->basePath($publicPath));
        }
        $this->app->singleton(BusinessSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Model::preventSilentlyDiscardingAttributes(! $this->app->isProduction());
        Gate::before(fn ($user, string $ability): ?bool => $user->isOwner() ? true : null);

        if (config('business.force_https')) {
            URL::forceScheme('https');
        }

        $business = $this->app->make(BusinessSettings::class)->all();
        config([
            'app.name' => $business['application_name'],
            'app.timezone' => $business['timezone'],
        ]);
        date_default_timezone_set((string) $business['timezone']);
        View::share('business', $business);
    }
}
