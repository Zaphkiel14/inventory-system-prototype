@props([
    'sidebar' => false,
])

@php
    // The link shows only the acronym, so its accessible name carries both.
    if (\App\Support\AppName::hasFullName()) {
        $attributes = $attributes->merge(['aria-label' => \App\Support\AppName::short().', '.\App\Support\AppName::full()]);
    }
@endphp

<x-app-name-tooltip>
    @if($sidebar)
        <flux:sidebar.brand :name="\App\Support\AppName::short()" {{ $attributes }}>
            <x-slot name="logo" class="flex aspect-square size-10 items-center justify-center">
                <img src="{{ asset('favicon.ico') }}" alt="" class="size-10 object-contain" />
            </x-slot>
        </flux:sidebar.brand>
    @else
        <flux:brand :name="\App\Support\AppName::short()" {{ $attributes }}>
            <x-slot name="logo" class="flex aspect-square size-10 items-center justify-center">
                <img src="{{ asset('favicon.ico') }}" alt="" class="size-10 object-contain" />
            </x-slot>
        </flux:brand>
    @endif
</x-app-name-tooltip>
