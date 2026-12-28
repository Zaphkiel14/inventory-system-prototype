<div class="space-y-4">
    {{-- Tour header: where you are in the walkthrough and how to move on --}}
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
                    Skip walkthrough
                </flux:button>
                <flux:button size="sm" variant="ghost" icon="play-circle" x-on:click="$dispatch('onboarding-tour-replay')">
                    Show me again
                </flux:button>
                <flux:button size="sm" icon="arrow-top-right-on-square" :href="$realUrl" wire:navigate
                    data-tour="tour.real-page">
                    Open the real page
                </flux:button>

                {{-- Jump to any module. Links only: visiting a step records no progress. --}}
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" icon="list-bullet" icon:trailing="chevron-down"
                        aria-label="All steps, currently step {{ $position }} of {{ $total }}"
                        data-test="onboarding-step-list">
                        All steps
                    </flux:button>

                    <flux:menu class="w-80 max-w-[calc(100vw-2rem)]">
                        <div class="flex items-baseline justify-between gap-2 px-2 py-1.5">
                            <flux:heading>Walkthrough steps</flux:heading>
                            <flux:text size="sm" class="tabular-nums">Step {{ $position }} of {{ $total }}</flux:text>
                        </div>

                        <flux:menu.separator />

                        <div class="max-h-[60vh] overflow-y-auto">
                            @foreach ($checklist as $item)
                                <flux:menu.item :href="$item['url']" wire:navigate
                                    wire:key="onboarding-tour-step-{{ $item['key'] }}"
                                    data-test="onboarding-step-list-item"
                                    :aria-current="$item['current'] ? 'step' : null"
                                    :icon="$item['complete'] ? 'check-circle' : ($item['icon'] ?: 'circle-stack')"
                                    :class="trim(($item['complete'] ? '[&_[data-flux-menu-item-icon]]:text-emerald-600 dark:[&_[data-flux-menu-item-icon]]:text-emerald-400 ' : '').($item['current'] ? 'bg-zinc-100 dark:bg-white/10' : ''))">
                                    <span @class([
                                        'truncate',
                                        'font-semibold' => $item['current'],
                                        'text-zinc-500 dark:text-zinc-400' => $item['complete'] && ! $item['current'],
                                    ])>{{ $item['label'] }}</span>
                                    @if ($item['complete'])
                                        <span class="sr-only">(done)</span>
                                    @endif

                                    @if ($item['current'])
                                        <x-slot:suffix>
                                            <flux:badge size="sm" color="blue" class="ms-auto shrink-0">Current</flux:badge>
                                        </x-slot:suffix>
                                    @endif
                                </flux:menu.item>
                            @endforeach
                        </div>
                    </flux:menu>
                </flux:dropdown>

                {{-- Back is a plain link to the previous step; disabled on step 1 so the row never shifts. --}}
                @if ($previousUrl)
                    <flux:button size="sm" icon="arrow-left" :href="$previousUrl" wire:navigate
                        data-test="onboarding-previous">
                        Back
                    </flux:button>
                @else
                    <flux:button size="sm" icon="arrow-left" disabled data-test="onboarding-previous-disabled">
                        Back
                    </flux:button>
                @endif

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
