{{-- An item's availability: ['text' => ..., 'color' => ..., 'level' => ...]. The level is spoken too, since colour alone isn't enough. --}}
@props(['badge'])

<flux:badge size="sm" :color="$badge['color']" {{ $attributes }}>
    {{ $badge['text'] }}<span class="sr-only">, {{ $badge['level'] }}</span>
</flux:badge>
