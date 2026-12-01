<?php

namespace App\Providers;

use App\Enums\OnboardingStep;
use App\Models\User;
use Illuminate\Support\ServiceProvider;
use Spatie\Onboard\Facades\Onboard;

/**
 * Registers one laravel-onboard step per OnboardingStep case, in tour order.
 *
 * Two package details shape this:
 *  - Callbacks are invoked as `app()->call($callback, ['model' => $user])`, so
 *    closure parameters must be named `$model`. Any other name makes the
 *    container build a fresh, empty User instead.
 *  - Routes aren't registered yet when providers boot, so the step link is a
 *    callable attribute, resolved only when a user's steps are read. That also
 *    keeps config:cache and console boot free of route lookups.
 */
class OnboardingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach (OnboardingStep::cases() as $case) {
            $step = Onboard::addStep($case->label())
                ->cta(__('Start'))
                ->completeIf(fn (User $model): bool => in_array($case->value, $model->onboarding_progress ?? [], true))
                ->attributes(fn (): array => ['link' => route('onboarding.tour', ['step' => $case->value])])
                ->attributes([
                    'key' => $case->value,
                    'description' => $case->description(),
                    'icon' => $case->icon(),
                ]);

            if ($case === OnboardingStep::Users) {
                $step->excludeIf(fn (User $model): bool => ! $case->isVisibleTo($model));
            }
        }
    }
}
