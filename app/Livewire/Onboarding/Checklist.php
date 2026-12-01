<?php

namespace App\Livewire\Onboarding;

use App\Enums\OnboardingStep;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;
use Spatie\Onboard\OnboardingStep as OnboardStep;

/**
 * Header widget showing the user's onboarding progress, with a Replay action.
 *
 * @property-read list<array{key: string, title: string, description: string, icon: string, link: string, cta: string, complete: bool}> $steps
 * @property-read int $percentage
 * @property-read bool $isVisible
 */
class Checklist extends Component
{
    /**
     * The steps this user takes (the Users step is excluded for non-admins).
     *
     * Completion is read from the user's progress column directly: laravel-onboard
     * memoizes completeIf() per step for the whole request, which would go stale
     * right after a step is marked viewed.
     *
     * @return list<array{key: string, title: string, description: string, icon: string, link: string, cta: string, complete: bool}>
     */
    #[Computed]
    public function steps(): array
    {
        $user = $this->user();
        $viewed = $user->onboarding_progress ?? [];

        return array_values($user->onboarding()->steps()
            ->map(fn (OnboardStep $step): array => [
                'key' => (string) $step->attribute('key'),
                'title' => (string) $step->attribute('title'),
                'description' => (string) $step->attribute('description'),
                'icon' => (string) $step->attribute('icon'),
                'link' => (string) $step->attribute('link'),
                'cta' => (string) $step->attribute('cta'),
                'complete' => in_array($step->attribute('key'), $viewed, true),
            ])
            ->all());
    }

    /**
     * Share of the user's steps viewed, 0 to 100.
     */
    #[Computed]
    public function percentage(): int
    {
        $steps = $this->steps;

        if ($steps === []) {
            return 100;
        }

        $done = count(array_filter($steps, fn (array $step): bool => $step['complete']));

        return (int) floor($done / count($steps) * 100);
    }

    /**
     * Whether the progress widget shows: hidden once onboarding is finished or
     * skipped. The Replay action stays available in the user menus.
     */
    #[Computed]
    public function isVisible(): bool
    {
        return $this->user()->needsOnboarding();
    }

    /**
     * Reset the current user's onboarding and start the tour again.
     */
    public function replay(): void
    {
        $user = $this->user();

        $user->resetOnboarding();

        $this->dispatch('onboarding-replayed');

        $this->redirectRoute('onboarding.tour', ['step' => OnboardingStep::visibleTo($user)[0]->value], navigate: true);
    }

    /**
     * Re-read progress after a tour step is completed.
     */
    #[On('onboarding-step-completed')]
    public function refreshProgress(): void
    {
        unset($this->steps, $this->percentage, $this->isVisible);
    }

    public function render(): View
    {
        return view('livewire.onboarding.checklist');
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}
