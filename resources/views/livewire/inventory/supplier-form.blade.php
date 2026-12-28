<flux:modal name="supplier-form" class="md:w-[560px]">
    <x-skeleton.modal wire:loading.block wire:target="__dispatch" :fields="5" label="Loading supplier…" />

    <div wire:loading.remove wire:target="__dispatch">
    <div class="space-y-6">
        <div>
            <flux:heading size="lg" level="2">
                {{ $form->supplier ? 'Edit supplier' : 'Add supplier' }}
            </flux:heading>
            <flux:text class="mt-1">Suppliers are picked when you receive stock.</flux:text>
        </div>

        <form wire:submit="save" class="space-y-4">
            <flux:input wire:model="form.name" label="Supplier Name" placeholder="e.g. MedSupply Trading Corp." required />

            <div class="field-row grid gap-4 sm:grid-cols-2">
                <flux:input wire:model="form.contact_person" label="Contact Person" placeholder="e.g. Juan Dela Cruz" />
                <flux:input wire:model="form.contact" label="Contact Number" placeholder="e.g. 0917 123 4567" />
            </div>

            <flux:input wire:model="form.email" type="email" label="Email" placeholder="orders@supplier.com" />

            <flux:input wire:model="form.address" label="Address" />

            <flux:textarea wire:model="form.notes" label="Notes" rows="2"
                placeholder="Payment terms, lead times, account numbers..." />

            <flux:field variant="inline">
                <x-field-label label="Active"
                    hint="Inactive suppliers can't be picked when receiving stock." />
                <flux:switch wire:model="form.is_active" />
                <flux:error name="form.is_active" />
            </flux:field>

            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">
                    {{ $form->supplier ? 'Save changes' : 'Save Supplier' }}
                </flux:button>
            </div>
        </form>
    </div>
    </div>
</flux:modal>
