<?php

namespace App\Providers;

use App\Helpers\Helper;
use App\Models\User;
use App\Support\UiKit\Format;
use App\View\Composers\AdminLayoutComposer;
use App\View\Composers\TicketComposer;
use Carbon\Carbon;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton('ticketapp', fn (): Helper => Helper::new());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Carbon::setLocale(config('app.locale'));

        // UI kit display formats (x-admin.amount, x-admin.date): French defaults, with the app's currency label.
        Format::$currency = 'DH';

        Schema::defaultStringLength(125);

        // A SuperAdmin passes every permission check (can(), @can, policies); the only role left.
        Gate::before(fn (User $user): ?bool => $user->hasRole('SuperAdmin') ? true : null);

        RateLimiter::for('api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->user()?->id ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request): Limit => Limit::perMinute(4)->by($request->user()?->id ?: $request->ip()));

        View::composer('theme.pages.Commercial.Invoice.index', TicketComposer::class);
        View::composer('layouts.admin', AdminLayoutComposer::class);
    }
}
