{{-- Status chips with live counts. They scroll sideways on phones and wrap from sm up. --}}
<div role="group" aria-label="Filter by status" class="-mx-1 mb-3 flex gap-2 overflow-x-auto p-1 sm:flex-wrap sm:overflow-visible">
    @foreach ($this->statusFilters() as $value => $label)
        <x-requisition-status-chip :value="$value" :label="$label" :count="$this->statusCounts[$value] ?? 0"
            :active="$status === $value" wire:key="status-chip-{{ $value }}"
            wire:click="$set('status', '{{ $value }}')" />
    @endforeach
</div>
