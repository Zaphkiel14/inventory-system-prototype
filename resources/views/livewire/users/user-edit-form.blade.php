<flux:modal name="user-edit-form" class="md:w-[520px]">
    <x-skeleton.modal wire:loading.block wire:target="__dispatch" :fields="5" label="Loading user…" />

    <div wire:loading.remove wire:target="__dispatch">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" level="2">Edit user</flux:heading>
                <flux:text class="mt-1">Update this user's details, access and alerts.</flux:text>
            </div>

            <form wire:submit="save" class="space-y-4">
                <flux:input wire:model="form.name" label="Name" autocomplete="off" required />

                <flux:input wire:model="form.email" label="Email" type="email" autocomplete="off" required />

                <div class="space-y-2">
                    <div class="grid gap-4 sm:grid-cols-2">
                        <flux:input wire:model="form.password" label="New password" type="password"
                            autocomplete="new-password" viewable />

                        <flux:input wire:model="form.password_confirmation" label="Confirm new password" type="password"
                            autocomplete="new-password" viewable />
                    </div>

                    <flux:text size="sm">Leave blank to keep the current password.</flux:text>
                </div>

                <div class="space-y-4 pt-2">
                    <flux:switch wire:model="form.is_admin" label="Admin" :disabled="$this->editingSelf"
                        :description="$this->editingSelf
                            ? 'Admins can add users and change their access. You can\'t remove your own admin access.'
                            : 'Admins can add users and change their access.'" />

                    <flux:switch wire:model="form.is_active" label="Active" :disabled="$this->editingSelf"
                        :description="$this->editingSelf
                            ? 'Inactive users can\'t sign in. You can\'t deactivate yourself.'
                            : 'Inactive users can\'t sign in.'" />

                    <flux:switch wire:model="form.notify_stock_alerts" label="Email stock alerts"
                        description="Send an email when an item drops to Reorder, Critical or Out of stock." />

                    <flux:switch wire:model="form.notify_new_requests" label="New request alerts"
                        description="Send an email when a new requisition request is submitted." />
                </div>

                <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                    <flux:modal.close>
                        <flux:button variant="ghost" type="button">Cancel</flux:button>
                    </flux:modal.close>

                    <flux:button type="submit" variant="primary">Save changes</flux:button>
                </div>
            </form>
        </div>
    </div>
</flux:modal>
