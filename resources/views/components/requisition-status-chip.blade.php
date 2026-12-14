{{--
One status filter chip on the Requisitions page, also drawn by the onboarding tour's demo copy.

A <flux:badge> in RequisitionStatus::color(), the same colour as the status badge in the table, so
the two can't drift apart. The group chips have no status: Needs action is orange and All is neutral.
The active chip is filled, ringed and ticked; the others are outlines.

Usage: <x-requisition-status-chip value="pending" label="Pending" :count="2" :active="false" />
--}}
@props(['value', 'label', 'count' => 0, 'active' => false])

@php
    $stage = $value === 'release' ? \App\Enums\RequisitionStatus::Approved : \App\Enums\RequisitionStatus::tryFrom($value);
    $color = $stage?->color() ?? ($value === 'action' ? 'orange' : 'zinc');
    $classes = [
        'shrink-0 cursor-pointer gap-1.5 py-1.5! ring-inset',
        'font-semibold ring-2 ring-current' => $active,
        'bg-transparent! ring-1 ring-current/30 hover:bg-zinc-800/5! dark:hover:bg-white/10!' => ! $active,
        'opacity-60' => ! $active && (int) $count === 0,
    ];
@endphp

<flux:badge as="button" :color="$color" :aria-pressed="$active ? 'true' : 'false'" data-test="status-chip-{{ $value }}"
    :title="$stage === \App\Enums\RequisitionStatus::Issued ? 'Includes requests closed with a balance' : null"
    {{ $attributes->class($classes) }}>
    @if ($active)
        <flux:icon name="check" variant="micro" />
    @endif
    {{ $label }}
    <span class="tabular-nums">{{ number_format((int) $count) }}</span>
</flux:badge>
