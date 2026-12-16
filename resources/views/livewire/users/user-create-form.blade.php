<flux:modal name="user-create-form" class="md:w-[520px]">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg" level="2">Add User</flux:heading>
            <flux:text class="mt-1">Create an account for a staff member, then share the password with them so they can sign in.</flux:text>
        </div>

        <form wire:submit="save" class="space-y-4">
            <flux:input wire:model="form.name" label="Name" autocomplete="off" required />

            <flux:input wire:model="form.email" label="Email" type="email" autocomplete="off" required />

            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.password" label="Password" type="password"
                    autocomplete="new-password" viewable required />

                <flux:input wire:model="form.password_confirmation" label="Confirm password" type="password"
                    autocomplete="new-password" viewable required />
            </div>

            <div class="space-y-4 pt-2">
                <flux:switch wire:model="form.is_admin" label="Admin"
                    description="Admins can add users and change their access." />

                <flux:switch wire:model="form.is_active" label="Active"
                    description="Inactive users can't sign in." />

                <flux:switch wire:model="form.notify_stock_alerts" label="Email stock alerts"
                    description="Send an email when an item drops to Reorder, Critical or Out of stock." />

                <flux:switch wire:model="form.notify_new_requests" label="New request alerts"
                    description="Send an email when a new requisition request is submitted." />
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">Save User</flux:button>
            </div>
        </form>
    </div>
</flux:modal>
