{{-- The count beside a sidebar link, read from the store that navigation.queue-badges fills. --}}
@props(['queue', 'label'])

<span x-data x-cloak x-show="$store['queue-{{ $queue }}'] > 0" class="shrink-0">
    <flux:badge size="sm" color="sky">
        <span x-text="$store['queue-{{ $queue }}']"></span>
        <span class="sr-only">{{ $label }}</span>
    </flux:badge>
</span>
