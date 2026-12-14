<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
    @include('partials.head')
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">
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
        <livewire:navigation.queue-badges queue="approvals" />
        <livewire:navigation.queue-badges queue="issuances" />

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

            <flux:sidebar.group expandable icon="document-text" heading="Requisitions" class="grid">

                <flux:sidebar.item :href="route('requisitions.requests')" wire:navigate.hover data-tour="nav.requests">
                    Requests
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('requisitions.approvals')" wire:navigate.hover data-tour="nav.approvals">
                    <span class="flex items-center justify-between gap-2">
                        Approvals
                        <x-queue-count queue="approvals" label="waiting for approval" />
                    </span>
                </flux:sidebar.item>

                <flux:sidebar.item :href="route('requisitions.issuances')" wire:navigate.hover data-tour="nav.issuances">
                    <span class="flex items-center justify-between gap-2">
                        Issuances
                        <x-queue-count queue="issuances" label="waiting for release" />
                    </span>
                </flux:sidebar.item>
            </flux:sidebar.group>

            <flux:sidebar.group expandable icon="document-text" heading="Property Management" class="grid">

                <flux:sidebar.item :href="route('property-management.register')" wire:navigate.hover data-tour="nav.property-register">
                    Property Register
                </flux:sidebar.item>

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
            <flux:sidebar.item icon="cog-6-tooth" :href="route('configurations.storage-locations')" wire:navigate.hover data-tour="nav.storage-locations">
                {{ __('Configurations') }}
            </flux:sidebar.item>
        </flux:sidebar.nav>
        @endpersist
    </flux:sidebar>

    {{-- Secondary header: breadcrumbs, theme toggle and profile menu --}}
    <flux:header sticky class="border-b border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-800">
        <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

        <x-app-breadcrumbs class="min-w-0 max-sm:hidden" />

        <flux:spacer />

        <div class="flex items-center gap-2">
            <livewire:onboarding.checklist />
            <x-theme-toggle />
            <x-header-user-menu />
        </div>
    </flux:header>

    {{ $slot }}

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
