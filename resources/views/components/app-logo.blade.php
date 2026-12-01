@props([
    'sidebar' => false,
])

@if($sidebar)
    <flux:sidebar.brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-10 items-center justify-center">
            <img src="{{ asset('favicon.ico') }}" alt="" class="size-10 object-contain" />
        </x-slot>
    </flux:sidebar.brand>
@else
    <flux:brand :name="config('app.name', 'Laravel')" {{ $attributes }}>
        <x-slot name="logo" class="flex aspect-square size-10 items-center justify-center">
            <img src="{{ asset('favicon.ico') }}" alt="" class="size-10 object-contain" />
        </x-slot>
    </flux:brand>
@endif
