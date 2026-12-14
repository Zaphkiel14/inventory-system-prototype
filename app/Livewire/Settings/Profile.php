<?php

namespace App\Livewire\Settings;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Enums\OnboardingStep;
use Flux\Flux;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Profile settings')]
class Profile extends Component
{
    use PasswordValidationRules, ProfileValidationRules;

    public string $name = '';

    public string $email = '';

    public bool $notify_stock_alerts = true;

    public bool $notify_new_requests = true;

    /** Required only when the email changes. */
    public string $current_password = '';

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->name = Auth::user()->name;
        $this->email = Auth::user()->email;
        $this->notify_stock_alerts = (bool) Auth::user()->notify_stock_alerts;
        $this->notify_new_requests = (bool) Auth::user()->notify_new_requests;
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        if (config('fortify.lowercase_usernames')) {
            $this->email = Str::lower($this->email);
        }

        // Changing the sign-in email takes over the account, so it needs the
        // current password. Name and alert changes don't.
        $emailChanged = $this->email !== $user->email;

        try {
            $validated = $this->validate([
                ...$this->profileRules($user->id),
                'notify_stock_alerts' => ['required', 'boolean'],
                'notify_new_requests' => ['required', 'boolean'],
                ...($emailChanged ? ['current_password' => $this->currentPasswordRules()] : []),
            ]);
        } finally {
            $this->reset('current_password');
        }

        $user->fill(Arr::except($validated, ['current_password']));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        Flux::toast(variant: 'success', text: __('Profile updated.'));
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Flux::toast(text: __('A new verification link has been sent to your email address.'));
    }

    /**
     * Reset the current user's onboarding and start the tour again.
     */
    public function replayOnboarding(): void
    {
        $user = Auth::user();

        $user->resetOnboarding();

        $this->dispatch('onboarding-replayed');

        $this->redirectRoute('onboarding.tour', ['step' => OnboardingStep::visibleTo($user)[0]->value], navigate: true);
    }

    #[Computed]
    public function hasUnverifiedEmail(): bool
    {
        $user = Auth::user();

        return $user instanceof MustVerifyEmail && ! $user->hasVerifiedEmail();
    }
}
