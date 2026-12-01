{{-- Placeholder for the deferred UserList component. Mirrors livewire/users/user-list.blade.php. --}}
<flux:card>
    <span class="sr-only" role="status">Loading users…</span>

    <flux:skeleton.group animate="pulse">
        <div class="mb-4">
            <flux:heading size="xl" level="2">Users</flux:heading>
            <flux:text class="mt-1">Manage who can sign in, who is an admin and who gets stock alerts.</flux:text>
        </div>

        <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center" aria-hidden="true">
            <div class="md:flex-1">
                <flux:skeleton class="h-8 w-full rounded-lg" />
            </div>

            <flux:skeleton class="h-8 w-28 shrink-0 rounded-lg" />
        </div>

        <x-skeleton.table-rows :rows="10" :columns="6" />

        <div class="mt-6 flex items-center justify-between gap-4" aria-hidden="true">
            <flux:skeleton.line class="w-40" />
            <flux:skeleton class="h-8 w-48 rounded-lg" />
        </div>
    </flux:skeleton.group>
</flux:card>
