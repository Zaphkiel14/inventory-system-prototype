{{--
Feeds a sidebar count into an Alpine store. The link draws its own badge from
the store because Flux prints a group's links twice (list and collapsed
dropdown), and a Livewire component must not appear in the page twice.
--}}
<div hidden wire:poll.60s data-test="queue-badges-{{ $queue }}">
    <span wire:key="queue-count-{{ $queue }}-{{ $this->count }}" x-data
        x-init="Alpine.store(@js('queue-'.$queue), {{ $this->count }})">
        @if ($this->count > 0)
            <flux:badge size="sm">{{ number_format($this->count) }}</flux:badge>
        @endif
    </span>
</div>
