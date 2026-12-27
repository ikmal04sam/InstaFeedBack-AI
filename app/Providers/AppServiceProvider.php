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
        foreach (['login' => 30, 'register' => 10, 'recovery' => 6] as $action => $maximum) {
            RateLimiter::for($action, fn (Request $request) => Limit::perMinute($maximum)
                ->by($request->ip())
                ->response(function (Request $request, array $headers) {
                    $message = 'Too many attempts. Try again in '.($headers['Retry-After'] ?? 60).' seconds.';

                    return $request->expectsJson()
                        ? response()->json(['message' => $message], 429, $headers)
                        : back()->withErrors(['email' => $message])->withHeaders($headers);
                }));
        }

        RateLimiter::for('assessments', function (Request $request) {
            $id = $request->user()->getAuthIdentifier();

            $reject = function (Request $request, array $headers) {
                $message = 'Too many reviews. Try again in '.($headers['Retry-After'] ?? 60).' seconds.';
                if ($request->expectsJson()) {
                    return response()->json(['message' => $message], 429, $headers);
                }

                return back()->withErrors([$request->routeIs('reviews.retry') ? 'retry' : 'content' => $message])->withHeaders($headers);
            };

            return [
                Limit::perMinute(6)->by('minute:'.$id)->response($reject),
                Limit::perHour(12)->by('hour:'.$id)->response($reject),
            ];
        });
        Gate::define('view-administration', fn (User $user): bool => $user->is_admin === true);
    }
}
