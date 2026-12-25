<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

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
        RateLimiter::for('assessments', fn (Request $request) => Limit::perMinute(6)
            ->by($request->user()->getAuthIdentifier())
            ->response(function (Request $request, array $headers) {
                $message = 'Too many reviews. Try again in '.($headers['Retry-After'] ?? 60).' seconds.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 429, $headers);
                }

                return back()->withErrors([$request->routeIs('reviews.retry') ? 'retry' : 'content' => $message])->withHeaders($headers);
            }));
        Gate::define('view-administration', fn (User $user): bool => $user->is_admin === true);
    }
}
