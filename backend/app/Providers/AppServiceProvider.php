<?php

namespace App\Providers;

use App\Models\Setting;
use App\Services\SiteService;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Paginator::useBootstrapFive();

        // Every public page gets the admin-editable settings ($S) and the downloadable builds for the footer.
        View::composer(['site.*', 'admin.layout'], function ($view) {
            $view->with('S', Setting::values());
            if (str_starts_with($view->name(), 'site.')) {
                $view->with('footerApks', app(SiteService::class)->apks());
            }
        });

        // Signed file links must use the host the mobile app actually called (emulator 10.0.2.2, LAN IP, domain).
        if (! $this->app->runningInConsole() && ! $this->app->runningUnitTests()) {
            URL::forceRootUrl(request()->getSchemeAndHttpHost());
        }
    }
}
