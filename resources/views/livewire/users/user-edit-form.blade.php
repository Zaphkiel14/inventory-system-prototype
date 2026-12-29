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

                <div class="field-row grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <x-field-label label="New password" hint="Leave blank to keep the current password." />
                        <flux:input wire:model="form.password" type="password" autocomplete="new-password" viewable />
                        <flux:error name="form.password" />
                    </flux:field>

                    <flux:input wire:model="form.password_confirmation" label="Confirm new password" type="password"
                        autocomplete="new-password" viewable x-bind:aria-required="!! $wire.form.password" />
                </div>

                <div class="space-y-4 pt-2">
                    <flux:field variant="inline">
                        <x-field-label label="Admin"
                            :hint="$this->editingSelf
                            ? 'Admins can add users and change their access. You can\'t remove your own admin access.'
                            : 'Admins can add users and change their access.'" />
                        <flux:switch wire:model="form.is_admin" :disabled="$this->editingSelf" />
                        <flux:error name="form.is_admin" />
                    </flux:field>

                    <flux:field variant="inline">
                        <x-field-label label="Active"
                            :hint="$this->editingSelf
                            ? 'Inactive users can\'t sign in. You can\'t deactivate yourself.'
                            : 'Inactive users can\'t sign in.'" />
                        <flux:switch wire:model="form.is_active" :disabled="$this->editingSelf" />
                        <flux:error name="form.is_active" />
                    </flux:field>

                    <flux:field variant="inline">
                        <x-field-label label="Email stock alerts"
                            hint="Send an email when an item drops to Reorder, Critical or Out of stock, and a weekly list of batches about to expire." />
                        <flux:switch wire:model="form.notify_stock_alerts" />
                        <flux:error name="form.notify_stock_alerts" />
                    </flux:field>

                    <flux:field variant="inline">
                        <x-field-label label="New request alerts"
                            hint="Send an email when a new requisition request is submitted." />
                        <flux:switch wire:model="form.notify_new_requests" />
                        <flux:error name="form.notify_new_requests" />
                    </flux:field>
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
