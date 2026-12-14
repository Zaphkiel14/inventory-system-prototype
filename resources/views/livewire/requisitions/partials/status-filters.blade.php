{{--
Status chips with live counts. Each is a <flux:badge> in RequisitionStatus::color(), the same colour
as the status badge in the table, so the two can't drift apart. The group chips have no status: Needs
action is orange and All is neutral.
The active chip is filled, ringed and ticked; the others are outlines. They scroll sideways on phones
and wrap from sm up.
--}}
<div role="group" aria-label="Filter by status" class="-mx-1 mb-3 flex gap-2 overflow-x-auto p-1 sm:flex-wrap sm:overflow-visible">
    @foreach ($this->statusFilters() as $value => $label)
        @php
            $active = $status === $value;
            $count = (int) ($this->statusCounts[$value] ?? 0);
            $stage = $value === 'release' ? \App\Enums\RequisitionStatus::Approved : \App\Enums\RequisitionStatus::tryFrom($value);
        @endphp

        <flux:badge as="button" :color="$stage?->color() ?? ($value === 'action' ? 'orange' : 'zinc')" wire:key="status-chip-{{ $value }}"
            wire:click="$set('status', '{{ $value }}')" aria-pressed="{{ $active ? 'true' : 'false' }}"
            data-test="status-chip-{{ $value }}"
            :title="$stage === \App\Enums\RequisitionStatus::Issued ? 'Includes requests closed with a balance' : null"
            @class([
                'shrink-0 cursor-pointer gap-1.5 py-1.5! ring-inset',
                'font-semibold ring-2 ring-current' => $active,
                'bg-transparent! ring-1 ring-current/30 hover:bg-zinc-800/5! dark:hover:bg-white/10!' => ! $active,
                'opacity-60' => ! $active && $count === 0,
            ])>
            @if ($active)
                <flux:icon name="check" variant="micro" />
            @endif
            {{ $label }}
            <span class="tabular-nums">{{ number_format($count) }}</span>
        </flux:badge>
    @endforeach
</div>
