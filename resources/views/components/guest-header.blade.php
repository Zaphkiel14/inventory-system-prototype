{{-- Header for pages outside the app shell (welcome + auth). Mirrors the app header, with the logo in place of breadcrumbs. --}}
<flux:header sticky {{ $attributes->class('max-sm:px-3! border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800') }}>
    {{-- Signed-out visitors may not know the acronym, so the full name is always visible here. --}}
    <a href="{{ route('home') }}" wire:navigate class="flex min-w-0 items-center gap-2 py-2" data-test="guest-brand">
        <img src="{{ asset('favicon.ico') }}" alt="" class="size-10 shrink-0 object-contain" />

        <span class="min-w-0 leading-tight">
            <span class="block text-base font-bold text-zinc-900 dark:text-white">{{ \App\Support\AppName::short() }}</span>

            @if (\App\Support\AppName::hasFullName())
                <x-app-full-name class="block text-[0.6875rem] text-zinc-600 dark:text-zinc-300" />
            @endif
        </span>
    </a>

    <flux:spacer />

    <div class="flex items-center gap-2">
        <x-theme-toggle />

        @auth
            <x-header-user-menu />
        @else
            @if (Route::has('login') && ! request()->routeIs('login'))
                <flux:button :href="route('login')" variant="ghost" size="sm" wire:navigate>
                    {{ __('Log in') }}
                </flux:button>
            @endif
        @endauth
    </div>
</flux:header>
