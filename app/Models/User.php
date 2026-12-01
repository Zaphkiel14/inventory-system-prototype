<?php

namespace App\Models;

use App\Support\InventoryCache;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Str;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Onboard\Concerns\GetsOnboarded;
use Spatie\Onboard\Concerns\Onboardable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property CarbonImmutable|null $email_verified_at
 * @property string $password
 * @property bool $notify_stock_alerts
 * @property bool $is_admin
 * @property bool $is_active
 * @property list<string>|null $onboarding_progress
 * @property CarbonImmutable|null $onboarding_completed_at
 * @property CarbonImmutable|null $onboarding_dismissed_at
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonImmutable|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'notify_stock_alerts'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, Onboardable, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use GetsOnboarded, HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

    protected static function booted(): void
    {
        // Names appear in the cached Transaction History user filter.
        static::saved(function (self $user): void {
            if ($user->wasChanged('name') || $user->wasRecentlyCreated) {
                InventoryCache::forgetLookup(InventoryCache::LOOKUP_TRANSACTION_USERS);
            }
        });
        static::deleted(fn () => InventoryCache::forgetLookup(InventoryCache::LOOKUP_TRANSACTION_USERS));
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'notify_stock_alerts' => 'boolean',
            'is_admin' => 'boolean',
            'is_active' => 'boolean',
            'onboarding_progress' => 'array',
            'onboarding_completed_at' => 'datetime',
            'onboarding_dismissed_at' => 'datetime',
        ];
    }

    /**
     * Whether the user can manage other user accounts. Inactive admins can't.
     */
    public function isAdmin(): bool
    {
        return $this->is_admin && $this->is_active;
    }

    /**
     * Scope a query to administrators.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAdmins(Builder $query): Builder
    {
        return $query->where('is_admin', true);
    }

    /**
     * Scope a query to users who may sign in.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    /**
     * Record that the user has viewed an onboarding tour step.
     */
    public function markOnboardingStepViewed(string $key): void
    {
        $progress = $this->onboarding_progress ?? [];

        if (! in_array($key, $progress, true)) {
            $progress[] = $key;
            $this->onboarding_progress = $progress;
            $this->save();
        }
    }

    /**
     * Whether the user has neither finished nor skipped the onboarding tour.
     */
    public function needsOnboarding(): bool
    {
        return $this->onboarding_completed_at === null && $this->onboarding_dismissed_at === null;
    }

    /**
     * Clear onboarding progress so the tour starts again.
     */
    public function resetOnboarding(): void
    {
        $this->forceFill([
            'onboarding_progress' => null,
            'onboarding_completed_at' => null,
            'onboarding_dismissed_at' => null,
        ])->save();
    }

    /**
     * Get the user's initials
     */
    public function initials(): string
    {
        $initials = Str::initials($this->name, true);

        return Str::length($initials) > 1
            ? Str::substr($initials, 0, 1).Str::substr($initials, -1)
            : $initials;
    }
}
