<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">
    {{-- First focusable element. A plain in-page anchor, so it also works after wire:navigate swaps the body. --}}
    <a href="#main-content"
        class="sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[100] focus:rounded-lg focus:bg-white focus:px-4 focus:py-2 focus:text-sm focus:font-medium focus:text-zinc-900 focus:shadow-lg focus:ring-2 focus:ring-accent dark:focus:bg-zinc-800 dark:focus:text-white">
        {{ __("Skip to main content") }}
    </a>

    <flux:sidebar sticky collapsible class="border-r border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-900">
        {{-- Persist the sidebar's contents rather than the <flux:sidebar> shell: Flux places the shell in the
             page grid with direct-child selectors, and a fresh shell also closes the mobile drawer on navigate.
             Active items stay in sync through Livewire's data-current tracking on wire:navigate.hover links, so no
             item may set :current (that opts it out of the tracking). --}}
        @persist('sidebar')
        <flux:sidebar.header>
            <x-app-logo :sidebar="true" href="{{ route('dashboard') }}" wire:navigate.hover />

            <flux:sidebar.collapse
                class="in-data-flux-sidebar-on-desktop:not-in-data-flux-sidebar-collapsed-desktop:-mr-2" />
        </flux:sidebar.header>

        {{-- One instance each, outside the groups; see the component view --}}
        <livewire:navigation.queue-badges queue="requisitions" />

        <flux:sidebar.nav>
            <flux:sidebar.item icon="home" :href="route('dashboard')" wire:navigate.hover>
                {{ __('Dashboard') }}
            </flux:sidebar.item>

            <flux:sidebar.group expandable icon="archive-box" heading="Inventory" class="grid">

                <flux:sidebar.item :href="route('inventory.stocks')" wire:navigate.hover data-tour="nav.stocks">
                    Inventory Stock
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('inventory.receiving')" wire:navigate.hover data-tour="nav.receiving">
                    Receiving
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('inventory.adjustments')" wire:navigate.hover data-tour="nav.adjustments">
                    Adjustments
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('inventory.items')" wire:navigate.hover data-tour="nav.items">
                    Items
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('inventory.categories')" wire:navigate.hover data-tour="nav.categories">
                    Categories
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('inventory.suppliers')" wire:navigate.hover data-tour="nav.suppliers">
                    Suppliers
                </flux:sidebar.item>

            </flux:sidebar.group>

            <flux:sidebar.item icon="clipboard-document-list" :href="route('requisitions.index')" wire:navigate.hover data-tour="nav.requisitions">
                <span class="flex items-center justify-between gap-2">
                    Requisitions
                    <x-queue-count queue="requisitions" label="needing action" />
                </span>
            </flux:sidebar.item>

            <flux:sidebar.group expandable icon="document-text" heading="Property Management" class="grid">

                <flux:sidebar.item :href="route('property-management.register')" wire:navigate.hover data-tour="nav.property-register">
                    Property Register
                </flux:sidebar.item>

                @can('view-registration-requests')
                    <flux:sidebar.item :href="route('property-management.registration-requests')" wire:navigate.hover data-tour="nav.registration-requests">
                        Registration Requests
                    </flux:sidebar.item>
                @endcan

                <flux:sidebar.item :href="route('property-management.ics')" wire:navigate.hover data-tour="nav.property-documents-ics">
                    Inventory Custodian Slips
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('property-management.par')" wire:navigate.hover data-tour="nav.property-documents">
                    Property Acknowledgment Receipts
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('property-management.tags')" wire:navigate.hover data-tour="nav.property-tags">
                    Property Tags
                </flux:sidebar.item>

            </flux:sidebar.group>

            <flux:sidebar.group expandable icon="chart-bar" heading="Monitoring" class="grid">

                <flux:sidebar.item :href="route('monitoring.reports')" wire:navigate.hover data-tour="nav.reports">
                    Reports
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('monitoring.stock-monitoring')" wire:navigate.hover data-tour="nav.stock-monitoring">
                    Stock Monitoring
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('monitoring.expiration-monitoring')" wire:navigate.hover data-tour="nav.expiration-monitoring">
                    Expiration Monitoring
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('monitoring.transaction-history')" wire:navigate.hover data-tour="nav.transaction-history">
                    Transaction History
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('monitoring.stock-reconciliation')" wire:navigate.hover data-tour="nav.stock-reconciliation">
                    Stock Reconciliation
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('monitoring.audit-logs')" wire:navigate.hover data-tour="nav.audit-logs">
                    Audit Logs
                </flux:sidebar.item>

            </flux:sidebar.group>

        </flux:sidebar.nav>

        <flux:spacer />

        <flux:sidebar.nav>
            @can('manage-users')
                <flux:sidebar.item icon="users" :href="route('users.index')" wire:navigate.hover data-tour="nav.users">
                    {{ __('Users') }}
                </flux:sidebar.item>
            @endcan
            <flux:sidebar.group expandable icon="cog-6-tooth" heading="Configurations" class="grid" data-tour="nav.storage-locations">

                <flux:sidebar.item :href="route('configurations.storage-locations')" wire:navigate.hover>
                    Storage Locations
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('configurations.property-settings')" wire:navigate.hover>
                    Property Settings
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('configurations.sticker-profiles')" wire:navigate.hover>
                    Sticker Profiles
                </flux:sidebar.item>

            </flux:sidebar.group>
        </flux:sidebar.nav>
        @endpersist
    </flux:sidebar>

    {{-- Secondary header: breadcrumbs, theme toggle and profile menu --}}
    <flux:header sticky class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <x-app-breadcrumbs class="min-w-0 max-sm:hidden" />

        {{-- Breadcrumbs are hidden on phones, so name the page here instead. --}}
        <span class="min-w-0 truncate text-sm font-medium text-zinc-800 sm:hidden dark:text-white" data-current-page-name>
            {{ \Illuminate\Support\Arr::last(\App\Support\Breadcrumbs::current())['label'] }}
        </span>

        <flux:spacer />

        <div class="flex items-center gap-2">
            <livewire:onboarding.checklist />
            <x-manual-button />
            <x-theme-toggle />
            <x-header-user-menu />
        </div>
    </flux:header>

    {{ $slot }}

    <x-confirm-dialog />

    {{-- Offline notice. Alpine, not wire:offline: Livewire directives only run inside a component, and the layout isn't one. --}}
    <div x-data="{ offline: ! navigator.onLine }" x-on:online.window="offline = false" x-on:offline.window="offline = true"
        x-show="offline" x-cloak x-transition.opacity role="status" aria-live="polite"
        class="fixed inset-x-4 bottom-4 z-50 mx-auto max-w-md">
        <flux:callout icon="signal-slash" color="amber"
            heading="{{ __('You are offline. Changes will not be saved until your connection returns.') }}" />
    </div>

    @persist('toast')
    <flux:toast.group>
        <flux:toast />
    </flux:toast.group>
    @endpersist

    @fluxScripts
</body>

</html>
