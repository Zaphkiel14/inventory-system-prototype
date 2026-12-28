{{-- Shows the full app name on hover or keyboard focus of the wrapped brand link. --}}
@if (\App\Support\AppName::hasFullName())
    <flux:tooltip position="bottom" align="start" class="flex min-w-0">
        {{ $slot }}

        <flux:tooltip.content class="max-w-64 leading-relaxed">
            <x-app-full-name tone="dark" />
        </flux:tooltip.content>
    </flux:tooltip>
@else
    {{ $slot }}
@endif
