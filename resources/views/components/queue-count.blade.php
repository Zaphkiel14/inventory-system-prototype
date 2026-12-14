{{--
The count beside a sidebar link, read from the store that navigation.queue-badges fills.

The x-init must stay: Alpine's $store only becomes reactive at the first Alpine.store() call, so a
badge that reads it before the deferred feeder has loaded would never update.
--}}
@props(['queue', 'label'])

<span x-data x-init="Alpine.store(@js('queue-'.$queue))" x-cloak x-show="$store['queue-{{ $queue }}'] > 0" class="shrink-0">
    <flux:badge size="sm" color="sky">
        <span x-text="$store['queue-{{ $queue }}']"></span>
        <span class="sr-only">{{ $label }}</span>
    </flux:badge>
</span>
