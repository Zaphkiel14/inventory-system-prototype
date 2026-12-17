{{-- Header for pages outside the app shell (welcome + auth). Mirrors the app header, with the logo in place of breadcrumbs. --}}
<flux:header sticky {{ $attributes->class('border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800') }}>
    <x-app-logo href="{{ route('home') }}" wire:navigate class="h-auto! min-h-10 min-w-0 [&>div:last-child]:whitespace-normal! [&>div:last-child]:leading-tight" />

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
