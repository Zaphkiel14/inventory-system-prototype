{{-- Header onboarding checklist. Hidden once onboarding is finished or skipped; Replay then lives in the user menus. --}}
<div>
    @if ($this->isVisible)
        @php
            $steps = $this->steps;
            $done = count(array_filter($steps, fn (array $step): bool => $step['complete']));
        @endphp

        <flux:dropdown position="bottom" align="end">
            <flux:tooltip content="Getting started" position="bottom">
                <flux:button variant="subtle" size="sm" icon="academic-cap" aria-label="Getting started checklist"
                    data-test="onboarding-checklist-button">
                    <span class="tabular-nums max-sm:sr-only">{{ $this->percentage }}%</span>
                </flux:button>
            </flux:tooltip>

            <flux:menu class="w-80 max-w-[calc(100vw-2rem)]">
                <div class="space-y-2 px-2 py-1.5">
                    <div class="flex items-baseline justify-between gap-2">
                        <flux:heading>Getting started</flux:heading>
                        <flux:text size="sm" class="tabular-nums">{{ $done }} of {{ count($steps) }}</flux:text>
                    </div>
                    <flux:progress :value="$this->percentage" color="emerald" aria-label="Walkthrough progress" />
                </div>

                <flux:menu.separator />

                <div class="max-h-[60vh] overflow-y-auto">
                    @foreach ($steps as $step)
                        <flux:menu.item :href="$step['link']" wire:navigate
                            :icon="$step['complete'] ? 'check-circle' : ($step['icon'] ?: 'circle-stack')"
                            :class="$step['complete'] ? '[&_[data-flux-menu-item-icon]]:text-emerald-600 dark:[&_[data-flux-menu-item-icon]]:text-emerald-400' : ''"
                            wire:key="onboarding-step-{{ $step['key'] }}">
                            <span @class(['truncate', 'text-zinc-500 dark:text-zinc-400' => $step['complete']])>{{ $step['title'] }}</span>
                            @if ($step['complete'])
                                <span class="sr-only">(done)</span>
                            @endif
                        </flux:menu.item>
                    @endforeach
                </div>

                <flux:menu.separator />

                <flux:menu.item icon="arrow-path" wire:click="replay" data-test="onboarding-replay">
                    Replay the walkthrough
                </flux:menu.item>
            </flux:menu>
        </flux:dropdown>
    @endif
</div>
