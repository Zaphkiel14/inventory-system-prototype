<div class="space-y-4">
    {{-- Tour header: where you are in the guide and how to move on --}}
    <flux:card size="sm" class="space-y-3">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
            <div class="flex min-w-0 items-start gap-3">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-accent/10 text-accent-content">
                    <flux:icon :icon="$stepEnum->icon()" class="size-5" />
                </div>
                <div class="min-w-0">
                    <flux:text size="sm">Step {{ $position }} of {{ $total }}</flux:text>
                    <flux:heading size="lg" level="1">{{ $stepEnum->label() }}</flux:heading>
                    <flux:text size="sm" class="mt-0.5">{{ $stepEnum->description() }}</flux:text>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 sm:shrink-0 sm:justify-end">
                <flux:button size="sm" variant="ghost" wire:click="skip" data-test="onboarding-skip">
                    Skip guide
                </flux:button>
                <flux:button size="sm" variant="ghost" icon="play-circle" x-on:click="$dispatch('onboarding-tour-replay')">
                    Show me again
                </flux:button>
                <flux:button size="sm" icon="arrow-top-right-on-square" :href="$realUrl" wire:navigate
                    data-tour="tour.real-page">
                    Open the real page
                </flux:button>
                <flux:button size="sm" variant="primary" icon:trailing="arrow-right" wire:click="complete"
                    data-tour="tour.next" data-test="onboarding-next">
                    {{ $position >= $total ? 'Finish' : 'Next' }}
                </flux:button>
            </div>
        </div>

        <flux:progress :value="$total > 0 ? (int) round($position / $total * 100) : 0" color="emerald"
            aria-label="Onboarding progress" />
    </flux:card>

    <flux:callout icon="beaker" color="amber" heading="Demo data — nothing is saved"
        text="This is a practice copy of the page filled with sample records. Buttons here don't change anything." />

    {{-- Read-only replica of the module screen --}}
    <div wire:key="onboarding-step-{{ $stepEnum->value }}">
        @include('livewire.onboarding.steps.'.$stepEnum->value)
    </div>
</div>
