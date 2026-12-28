<?php

namespace App\Providers;

use App\Actions\Fortify\ResetUserPassword;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\RequirePasswordConfirmation;
use App\Http\Responses\GenericPasswordResetLinkResponse;
use App\Models\User;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Fortify\Fortify;
use Livewire\Livewire;

class FortifyServiceProvider extends ServiceProvider
{
    /** Minimum time a failed password login takes (SessionGuard uses the same). */
    private const LOGIN_TIMEBOX_MICROSECONDS = 200_000;

    /** Request attribute holding the user this request has already verified. */
    private const VERIFIED_USER_ATTRIBUTE = 'auth.verified_login_user';

    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(FailedPasswordResetLinkRequestResponse::class, GenericPasswordResetLinkResponse::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureActions();
        $this->configureAuthentication();
        $this->configureViews();
        $this->configureRateLimiting();
        $this->configurePersistentMiddleware();
    }

    /**
     * Re-run these on every Livewire request from a page that used them, so an
     * open page can't keep firing actions after the password confirmation
     * lapses, the account is deactivated or the password changed elsewhere.
     */
    private function configurePersistentMiddleware(): void
    {
        Livewire::addPersistentMiddleware([
            RequirePasswordConfirmation::class,
            EnsureUserIsActive::class,
            AuthenticateSession::class,
        ]);
    }

    /**
     * Configure Fortify actions. Accounts are created by administrators, so
     * there is no self-registration action.
     */
    private function configureActions(): void
    {
        Fortify::resetUserPasswordsUsing(ResetUserPassword::class);
    }

    /**
     * Only active users may sign in, by password.
     *
     * Unknown emails, wrong passwords and inactive accounts must take the same
     * time, so the email lookup can't be probed: an unknown email still pays
     * for one hash, and failures are padded by a Timebox like SessionGuard's.
     *
     * A verified user is kept on the request, so calling this again in the same
     * request costs no second lookup or hash check. Failures are never kept.
     */
    private function configureAuthentication(): void
    {
        Fortify::authenticateUsing(function (Request $request): ?User {
            $verified = $request->attributes->get(self::VERIFIED_USER_ATTRIBUTE);

            if ($verified instanceof User) {
                return $verified;
            }

            return (new Timebox)->call(function (Timebox $timebox) use ($request): ?User {
                $password = (string) $request->input('password');

                $user = User::query()
                    ->where(Fortify::username(), (string) $request->input(Fortify::username()))
                    ->first();

                if ($user === null) {
                    Hash::make($password);

                    return null;
                }

                if (! Hash::check($password, $user->password) || ! $user->is_active) {
                    return null;
                }

                $request->attributes->set(self::VERIFIED_USER_ATTRIBUTE, $user);
                $timebox->returnEarly();

                return $user;
            }, self::LOGIN_TIMEBOX_MICROSECONDS);
        });
    }

    /**
     * Configure Fortify views.
     */
    private function configureViews(): void
    {
        Fortify::loginView(fn () => view('livewire.auth.login'));
        Fortify::verifyEmailView(fn () => view('livewire.auth.verify-email'));
        Fortify::confirmPasswordView(fn () => view('livewire.auth.confirm-password'));
        Fortify::resetPasswordView(fn () => view('livewire.auth.reset-password'));
        Fortify::requestPasswordResetLinkView(fn () => view('livewire.auth.forgot-password'));
    }

    /**
     * Configure rate limiting.
     */
    private function configureRateLimiting(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $throttleKey = Str::transliterate(Str::lower($request->input(Fortify::username())).'|'.$request->ip());

            return Limit::perMinute(5)->by($throttleKey);
        });
    }
}
