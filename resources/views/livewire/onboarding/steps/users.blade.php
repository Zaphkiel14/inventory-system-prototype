{{-- Replica of livewire/users/user-list.blade.php. Demo people only (from $demo), never real accounts.
     Read-only: no wire: actions. --}}
<flux:card>
    <div class="mb-4">
        <flux:heading size="xl" level="2">Users</flux:heading>
        <flux:text class="mt-1">Manage who can sign in, who is an admin and who gets stock alerts.</flux:text>
    </div>

    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search users" icon="magnifying-glass" size="sm" placeholder="Search name or email" />
        </div>
        <flux:button type="button" size="sm" icon="plus" data-tour="users.add">Add User</flux:button>
    </div>

    <flux:table data-tour="users.table">
        <flux:table.columns>
            <flux:table.column sortable>Name</flux:table.column>
            <flux:table.column sortable>Email</flux:table.column>
            <flux:table.column sortable>Role</flux:table.column>
            <flux:table.column sortable>Status</flux:table.column>
            <flux:table.column sortable>Created</flux:table.column>
            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($demo['rows'] ?? [] as $row)
                @php $isAdmin = ! empty($row['is_admin']); @endphp
                <flux:table.row :key="'demo-user-'.$loop->index">
                    <flux:table.cell variant="strong">
                        <div class="flex items-center gap-2">
                            <flux:avatar size="xs" :name="$row['name'] ?? ''" />
                            <span>{{ $row['name'] ?? '' }}</span>
                        </div>
                    </flux:table.cell>
                    <flux:table.cell>{{ $row['email'] ?? '' }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$isAdmin ? 'indigo' : 'zinc'"
                            :data-tour="$loop->first ? 'users.role' : null">
                            {{ $isAdmin ? 'Admin' : 'Staff' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$row['status_color'] ?? 'green'">{{ $row['status_label'] ?? 'Active' }}</flux:badge>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">{{ $row['created'] ?? $row['last_login'] ?? '—' }}</flux:table.cell>
                    <flux:table.cell>
                        <div class="flex justify-end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button type="button" variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom"
                                    aria-label="Actions" :data-tour="$loop->first ? 'users.actions' : null" />
                                <flux:menu>
                                    <flux:menu.item icon="pencil-square">Edit</flux:menu.item>
                                    <flux:menu.separator />
                                    <flux:menu.item :icon="$isAdmin ? 'shield-exclamation' : 'shield-check'">
                                        {{ $isAdmin ? 'Remove admin' : 'Make admin' }}
                                    </flux:menu.item>
                                    <flux:menu.item icon="no-symbol" variant="danger">Deactivate</flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'users.add', 'title' => 'Add staff', 'description' => 'Only admins create accounts. Add a user with a password, then share it with them so they can sign in.', 'side' => 'left'],
    ['anchor' => 'users.role', 'title' => 'Admin or staff', 'description' => 'Admins can manage users. Everyone else can use every inventory page.'],
    ['anchor' => 'users.actions', 'title' => 'Edit or deactivate', 'description' => 'Deactivate someone who has left instead of deleting them, so their history stays intact. You cannot change your own role.', 'side' => 'left'],
]" />
