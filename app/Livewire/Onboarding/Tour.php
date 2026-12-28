<?php

namespace App\Livewire\Onboarding;

use App\Enums\OnboardingStep;
use App\Models\User;
use App\Support\Onboarding\DemoScenario;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One step of the onboarding tour: a read-only replica of a module screen fed
 * by DemoScenario. Nothing here is bound to a write action except the user's
 * own onboarding columns, so the tour can't touch stock, the ledger, audit
 * logs or mail.
 */
#[Title('Walkthrough')]
class Tour extends Component
{
    /** Session flag: a tour step has been opened in this login session. */
    public const STARTED_SESSION_KEY = 'onboarding.tour_started';

    /** The OnboardingStep value, validated in mount(). */
    #[Locked]
    public string $step;

    public function mount(string $step): void
    {
        $stepEnum = OnboardingStep::tryFrom($step);

        abort_unless($stepEnum !== null && $stepEnum->isVisibleTo($this->user()), 404);

        $this->step = $stepEnum->value;

        session()->put(self::STARTED_SESSION_KEY, true);
    }

    /**
     * Record this step as viewed and move on to the next step the user can
     * take. Finishing the last one completes onboarding.
     */
    public function complete(): void
    {
        $user = $this->user();
        $current = $this->visibleStepEnum();

        $user->markOnboardingStepViewed($current->value);

        $this->dispatch('onboarding-step-completed', step: $current->value);

        $next = $this->nextStep($user, $current);

        if ($next !== null) {
            $this->redirectRoute('onboarding.tour', ['step' => $next->value], navigate: true);

            return;
        }

        $user->forceFill(['onboarding_completed_at' => now()])->save();

        $this->redirectRoute('dashboard', navigate: true);
    }

    /**
     * Dismiss the tour. It can be replayed from the user menu or Settings.
     */
    public function skip(): void
    {
        $this->user()->forceFill(['onboarding_dismissed_at' => now()])->save();

        $this->redirectRoute('dashboard', navigate: true);
    }

    public function render(): View
    {
        $user = $this->user();
        $stepEnum = $this->visibleStepEnum();
        $steps = OnboardingStep::visibleTo($user);
        $previous = $this->previousStep($user, $stepEnum);

        return view('livewire.onboarding.tour', [
            'demo' => DemoScenario::for($stepEnum),
            'stepEnum' => $stepEnum,
            'position' => array_search($stepEnum, $steps, true) + 1,
            'total' => count($steps),
            'realUrl' => route($stepEnum->realRoute()),
            'previousUrl' => $previous === null ? null : route('onboarding.tour', ['step' => $previous->value]),
            'checklist' => $this->checklist($user, $stepEnum),
        ]);
    }

    /**
     * Every step the user can take, in tour order, for jumping straight to one.
     * Completion is read from the progress column directly, as
     * Checklist::steps() does. Building this never writes progress: the links
     * are plain GETs to the tour route, which mount() checks for visibility.
     *
     * @return list<array{key: string, label: string, icon: string, url: string, complete: bool, current: bool}>
     */
    private function checklist(User $user, OnboardingStep $current): array
    {
        $viewed = $user->onboarding_progress ?? [];

        return array_map(fn (OnboardingStep $step): array => [
            'key' => $step->value,
            'label' => $step->label(),
            'icon' => $step->icon(),
            'url' => route('onboarding.tour', ['step' => $step->value]),
            'complete' => in_array($step->value, $viewed, true),
            'current' => $step === $current,
        ], OnboardingStep::visibleTo($user));
    }

    /**
     * The current step, re-checked on every request: an admin demoted while the
     * Users step is open loses it on their next action, not just on reload.
     */
    private function visibleStepEnum(): OnboardingStep
    {
        $stepEnum = OnboardingStep::from($this->step);

        abort_unless($stepEnum->isVisibleTo($this->user()), 404);

        return $stepEnum;
    }

    private function nextStep(User $user, OnboardingStep $current): ?OnboardingStep
    {
        $steps = OnboardingStep::visibleTo($user);
        $index = array_search($current, $steps, true);

        return $index === false ? null : ($steps[$index + 1] ?? null);
    }

    private function previousStep(User $user, OnboardingStep $current): ?OnboardingStep
    {
        $steps = OnboardingStep::visibleTo($user);
        $index = array_search($current, $steps, true);

        return $index === false ? null : ($steps[$index - 1] ?? null);
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
