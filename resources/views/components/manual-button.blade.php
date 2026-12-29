{{-- Header link to the in-app User Manual. --}}
<flux:tooltip :content="__('User manual')" position="bottom">
    <flux:button {{ $attributes }} variant="subtle" square icon="book-open" icon:variant="mini"
        :href="route('manual.index')" :aria-label="__('User manual')" wire:navigate data-test="header-manual-button" />
</flux:tooltip>
