<?php

namespace App\Providers;

use App\Models\User;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use App\Services\Inventory\StockStatusMonitor;
use App\Support\IntegrationSettings;
use App\Support\InventoryCache;
use App\Support\RaceSafeFilesystem;
use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Queue\Events\JobProcessed;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Sanctum\PersonalAccessToken;
use Livewire\Blaze\Blaze;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Compiled views are replaced by parallel requests; see RaceSafeFilesystem.
        $this->app->singleton('files', fn (): RaceSafeFilesystem => new RaceSafeFilesystem);

        $this->app->singleton(StockStatusMonitor::class);

        // One instance per request / queue job, so its in-memory area list
        // never outlives the request (scoped instances are flushed per job).
        $this->app->scoped(AdministrativeAreaService::class);

        $this->registerTelescope();
    }

    /**
     * Register Telescope only when telescope.enabled is true (TELESCOPE_ENABLED,
     * never in production). It isn't auto-discovered, so it loads only from here.
     */
    protected function registerTelescope(): void
    {
        if (config('telescope.enabled')
            && class_exists(\Laravel\Telescope\TelescopeServiceProvider::class)) {
            $this->app->register(\Laravel\Telescope\TelescopeServiceProvider::class);
            $this->app->register(TelescopeServiceProvider::class);
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTrustedProxies();
        $this->configureBlaze();
        $this->configureLedgerBumps();
        $this->configureGates();
        $this->configureRateLimiters();
    }

    /**
     * The reports API is open to anonymous callers, so it's throttled per IP.
     */
    /**
     * Believe forwarded headers only from the configured proxies. Set here
     * because bootstrap/app.php runs its middleware setup before config loads.
     */
    protected function configureTrustedProxies(): void
    {
        $trusted = config('app.trusted_proxies');

        if (is_string($trusted) && filled($trusted)) {
            TrustProxies::at($trusted === '*' ? '*' : array_map(trim(...), explode(',', $trusted)));
        }
    }

    protected function configureRateLimiters(): void
    {
        RateLimiter::for('reports-api', fn (Request $request): Limit => Limit::perMinute(60)->by($request->ip()));

        // Integration tokens are limited per token (falling back to the user), not per IP.
        RateLimiter::for('integration-api', function (Request $request): Limit {
            $token = $request->user()?->currentAccessToken();
            $key = $token instanceof PersonalAccessToken
                ? 'token:'.$token->getKey()
                : 'user:'.($request->user()?->getAuthIdentifier() ?? $request->ip());

            return Limit::perMinute(60)->by($key);
        });
    }

    /**
     * Only active administrators may manage user accounts or switch optional
     * features. Registration Requests is theirs too until an admin shows it to
     * all active staff. Every other staff page stays open to any authenticated
     * user.
     */
    protected function configureGates(): void
    {
        Gate::define('manage-users', fn (User $user): bool => $user->isAdmin());
        Gate::define('manage-features', fn (User $user): bool => $user->isAdmin());
        Gate::define('view-registration-requests', fn (User $user): bool => $user->is_active
            && ($user->isAdmin() || IntegrationSettings::registrationRequestsVisible()));
    }

    /**
     * InventoryCache::bumpLedger() schedules one version write per outermost
     * commit behind a static flag. Clear the flag whenever its callback may
     * have been dropped (any rollback, savepoints included) and at the end of
     * every queue job, so a long-running worker can never stop bumping.
     */
    protected function configureLedgerBumps(): void
    {
        InventoryCache::resetPendingBump();

        Event::listen(TransactionRolledBack::class, fn () => InventoryCache::resetPendingBump());
        Event::listen(JobProcessed::class, fn () => InventoryCache::resetPendingBump());
        Event::listen(JobFailed::class, fn () => InventoryCache::resetPendingBump());
    }

    /**
     * Compile all of the app's anonymous Blade components with Blaze.
     */
    protected function configureBlaze(): void
    {
        Blaze::optimize()->in(resource_path('views/components'));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        // Outside production: throw on lazy loading, on filling unfillable
        // attributes, and on reading attributes that weren't selected.
        Model::shouldBeStrict(! app()->isProduction());

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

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
