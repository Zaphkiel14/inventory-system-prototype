@blaze(fold: true)
{{--
Loading body for a modal that opens instantly while its record loads on the server.
Pair it with the real body: <x-skeleton.modal wire:loading.block wire:target="view" :fields="4" />
fields: number of label + input rows. columns: 1 or 2 (two-up grid from sm). table: rows of a line-item table (0 hides it).
--}}
@props(['fields' => 4, 'columns' => 1, 'table' => 0, 'label' => 'Loading details…'])

<div {{ $attributes->class('space-y-6') }}>
    <span class="sr-only" role="status">{{ $label }}</span>

    <flux:skeleton.group animate="shimmer" class="space-y-6" aria-hidden="true">
        <div class="flex flex-col gap-2 pr-8">
            <flux:skeleton.line size="lg" class="w-48" />
            <flux:skeleton.line class="w-3/4" />
        </div>

        @if ($fields > 0)
            <div @class(['grid gap-4', 'sm:grid-cols-2' => $columns > 1])>
                @foreach (range(1, $fields) as $field)
                    <div class="flex flex-col gap-2">
                        <flux:skeleton.line class="w-24" />
                        <flux:skeleton class="h-10 w-full rounded-lg" />
                    </div>
                @endforeach
            </div>
        @endif

        @if ($table > 0)
            <div class="space-y-3 rounded-lg border border-zinc-200 p-3 dark:border-white/10">
                @foreach (range(1, $table) as $row)
                    <div class="flex items-center gap-4">
                        <flux:skeleton.line class="w-1/3" />
                        <flux:skeleton.line class="w-1/6" />
                        <flux:skeleton.line class="ms-auto w-16" />
                    </div>
                @endforeach
            </div>
        @endif

        <div class="flex justify-end gap-2">
            <flux:skeleton class="h-10 w-20 rounded-lg" />
            <flux:skeleton class="h-10 w-28 rounded-lg" />
        </div>
    </flux:skeleton.group>
</div>
