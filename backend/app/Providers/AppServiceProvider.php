<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Catch lazy loading, silently discarded attributes and missing attributes during development.
        Model::shouldBeStrict(! $this->app->isProduction());

        // Named limiters for `throttle:<name>` (limits in config/smarthome.php `rate_limits`).
        foreach (['register', 'invitation_lookup', 'pairing', 'discovery_scan', 'discovery_probe'] as $name) {
            RateLimiter::for($name, fn (Request $request) => Limit::perMinute((int) config("smarthome.rate_limits.{$name}", 10))
                ->by($request->user()?->id ?: $request->ip()));
        }

        // Home-wide actions (pairing, discovery, invitations, members): `can:owner`.
        Gate::define('owner', fn (User $user) => $user->isOwner());

        // `{member}` resolves member accounts only: the owner can't be edited or removed through /members.
        Route::bind('member', fn (string $id) => User::query()->members()->findOrFail($id));
    }
}
