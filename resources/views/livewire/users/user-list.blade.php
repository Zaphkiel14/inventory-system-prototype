<flux:card>

    <div class="mb-4">
        <flux:heading size="xl" level="1">Users</flux:heading>
        <flux:text class="mt-1">Manage who can sign in, who is an admin and who gets stock alerts.</flux:text>
    </div>

    {{-- Toolbar --}}
    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search users" icon="magnifying-glass" size="sm" placeholder="Search name or email"
                wire:model.live.debounce.500ms="search" />
        </div>

        <flux:button size="sm" variant="primary" icon="plus" x-on:click="$flux.modal('user-create-form').show()">
            Add user
        </flux:button>
    </div>

    <x-table-sort :options="$this->sortOptions()" :sort-by="$sortBy" :direction="$sortDirection" />
    <x-result-count :total="$this->users->total()" />
    <flux:table :paginate="$this->users" class="stack-table transition-opacity"
        wire:loading.delay.class="opacity-60"
        wire:target="search,sort,toggleAdmin,toggleActive,gotoPage,nextPage,previousPage,setPage">
        <flux:table.columns>
            <flux:table.column sortable :sorted="$sortBy === 'name'" :aria-sort="$sortBy === 'name' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('name')">
                Name
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'email'" :aria-sort="$sortBy === 'email' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('email')">
                Email
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'is_admin'" :aria-sort="$sortBy === 'is_admin' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('is_admin')">
                Role
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'is_active'" :aria-sort="$sortBy === 'is_active' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('is_active')">
                Status
            </flux:table.column>

            <flux:table.column sortable :sorted="$sortBy === 'created_at'" :aria-sort="$sortBy === 'created_at' ? ($sortDirection === 'asc' ? 'ascending' : 'descending') : null" :direction="$sortDirection"
                wire:click="sort('created_at')">
                Created
            </flux:table.column>

            <flux:table.column />
        </flux:table.columns>

        <flux:table.rows>
            @forelse ($this->users as $user)
                @php
                    $isSelf = $user->is(auth()->user());
                @endphp

                <flux:table.row :key="$user->id">
                    <flux:table.cell variant="strong">
                        <div class="flex items-center gap-2">
                            <flux:avatar size="xs" :name="$user->name" :initials="$user->initials()" />
                            <span>{{ $user->name }}</span>
                            @if ($isSelf)
                                <flux:badge size="sm" color="sky">You</flux:badge>
                            @endif
                        </div>
                    </flux:table.cell>

                    <flux:table.cell>{{ $user->email }}</flux:table.cell>

                    <flux:table.cell>
                        <flux:badge size="sm" :color="$user->is_admin ? 'indigo' : 'zinc'">
                            {{ $user->is_admin ? 'Admin' : 'Staff' }}
                        </flux:badge>
                    </flux:table.cell>

                    <flux:table.cell>
                        <flux:badge size="sm" :color="$user->is_active ? 'green' : 'zinc'">
                            {{ $user->is_active ? 'Active' : 'Inactive' }}
                        </flux:badge>
                    </flux:table.cell>

                    <flux:table.cell class="whitespace-nowrap">
                        {{ $user->created_at?->format('M d, Y') ?? '—' }}
                    </flux:table.cell>

                    <flux:table.cell>
                        <div class="flex justify-end">
                            <flux:dropdown position="bottom" align="end">
                                <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" inset="top bottom"
                                    aria-label="Actions for {{ $user->name }}" />

                                <flux:menu>
                                    <flux:menu.item icon="pencil-square" wire:click="openEdit({{ $user->id }})">
                                        Edit
                                    </flux:menu.item>

                                    <flux:menu.separator />

                                    <flux:menu.item :icon="$user->is_admin ? 'shield-exclamation' : 'shield-check'"
                                        :disabled="$isSelf"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: {{ \Illuminate\Support\Js::from($user->is_admin ? 'Remove admin access?' : 'Make this user an admin?') }},
                                            message: {{ \Illuminate\Support\Js::from($user->is_admin ? $user->name.' will lose access to user management.' : $user->name.' will be able to manage users.') }},
                                            confirmLabel: {{ \Illuminate\Support\Js::from($user->is_admin ? 'Remove admin access' : 'Make admin') }},
                                            destructive: {{ \Illuminate\Support\Js::from((bool) $user->is_admin) }},
                                            run: () => $wire.toggleAdmin({{ \Illuminate\Support\Js::from($user->id) }}),
                                        })">
                                        {{ $user->is_admin ? 'Remove admin' : 'Make admin' }}
                                    </flux:menu.item>

                                    <flux:menu.item :icon="$user->is_active ? 'no-symbol' : 'check-circle'"
                                        :variant="$user->is_active ? 'danger' : null"
                                        :disabled="$isSelf"
                                        x-on:click="$dispatch('confirm-action', {
                                            title: {{ \Illuminate\Support\Js::from($user->is_active ? 'Deactivate this user?' : 'Activate this user?') }},
                                            message: {{ \Illuminate\Support\Js::from($user->is_active ? $user->name.' will no longer be able to sign in.' : $user->name.' will be able to sign in again.') }},
                                            confirmLabel: {{ \Illuminate\Support\Js::from($user->is_active ? 'Deactivate user' : 'Activate user') }},
                                            destructive: {{ \Illuminate\Support\Js::from((bool) $user->is_active) }},
                                            run: () => $wire.toggleActive({{ \Illuminate\Support\Js::from($user->id) }}),
                                        })">
                                        {{ $user->is_active ? 'Deactivate' : 'Activate' }}
                                    </flux:menu.item>
                                </flux:menu>
                            </flux:dropdown>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @empty
                <flux:table.row>
                    <flux:table.cell colspan="6">
                        <div class="flex flex-col items-center justify-center gap-2 py-8 text-center">
                            <flux:icon name="users" variant="outline" class="size-8 text-zinc-400" />
                            <flux:heading size="sm">No users found</flux:heading>
                            <flux:text size="sm" class="text-zinc-500">
                                Try a different search, or add a user.
                            </flux:text>
                        </div>
                    </flux:table.cell>
                </flux:table.row>
            @endforelse
        </flux:table.rows>
    </flux:table>

    <livewire:users.user-create-form />
    <livewire:users.user-edit-form />
</flux:card>
