{{--
Status badge(s) for a requisition. A request closed with balance is stored as
Issued, so the closure is shown next to it; with nothing ever released it reads
"Closed" instead.

Usage: <x-requisition-status :requisition="$request" :released="$releasedQty" />
--}}
@props(['requisition', 'released' => 0])

@if ($requisition->wasClosedWithBalance() && (int) $released === 0)
    <flux:badge size="sm" color="zinc" :title="$requisition->close_reason">{{ __('Closed') }}</flux:badge>
@elseif ($requisition->status)
    <span class="inline-flex flex-wrap items-center gap-1">
        <flux:badge size="sm" :color="$requisition->status->color()">{{ $requisition->status->label() }}</flux:badge>
        @if ($requisition->wasClosedWithBalance())
            <flux:badge size="sm" color="zinc" :title="$requisition->close_reason">{{ __('Closed with balance') }}</flux:badge>
        @endif
    </span>
@endif
