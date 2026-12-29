<flux:modal name="edit-item" class="md:w-[600px]">
    <x-skeleton.modal wire:loading.block wire:target="__dispatch" :fields="6" :columns="2" label="Loading item…" />

    <div wire:loading.remove wire:target="__dispatch">
    <div class="space-y-6">

        <div>
            <flux:heading size="lg" level="2">Edit inventory item</flux:heading>
            <flux:text class="mt-1">
                Update this item's details and stock settings.
            </flux:text>
        </div>

        <form wire:submit="save" class="space-y-4">

            <flux:input wire:model="form.item_code" label="Item Code" placeholder="e.g. MED-001" required />

            <flux:field>
                <x-field-label label="Item Name"
                    hint='Enter the exact full name: brand, model or size, and what the product is. Example: "Epson 005 Black Ink Bottle", not "Black ink" or "Epson 005".' />
                <flux:input wire:model="form.name" placeholder="e.g. Epson 005 Black Ink Bottle" required />
                <flux:error name="form.name" />
            </flux:field>

            {{-- Categories --}}
            <x-pillbox wire:model="form.category_ids" label="Categories" placeholder="Select categories..."
                :options="$this->categories->pluck('name', 'id')" />
            <flux:input wire:model="form.unit" label="Unit" placeholder="e.g. Pieces, Boxes" required />

            <div class="field-row grid grid-cols-2 gap-4">
                <flux:input wire:model="form.minimum_stock" type="number" label="Minimum Stock" min="0" placeholder="0" required />
                <flux:input wire:model="form.reorder_level" type="number" label="Reorder Level" min="0" placeholder="0" required />
            </div>

            <div class="grid grid-cols-2 items-start gap-4">
                <flux:field variant="inline">
                    <flux:checkbox wire:model="form.requires_expiry" />
                    <x-field-label label="Requires Expiry"
                        hint="Item has an expiration date." />
                    <flux:error name="form.requires_expiry" />
                </flux:field>
                <flux:field variant="inline">
                    <flux:checkbox wire:model="form.is_active" />
                    <x-field-label label="Active"
                        hint="Item is available for use." />
                    <flux:error name="form.is_active" />
                </flux:field>
            </div>

            <div class="space-y-4">
                <flux:field variant="inline">
                    <flux:switch wire:model="form.is_property" />
                    <x-field-label label="Is Property (Equipment / Semi-Expendable)"
                        hint="Issued units go on an ICS or PAR instead of being consumed." />
                    <flux:error name="form.is_property" />
                </flux:field>

                <div x-cloak x-show="$wire.form.is_property">
                    <flux:field>
                        <x-field-label label="Default Useful Life (Years)"
                            hint="Pre-filled on this item's ICS and PAR lines." />
                        <flux:input wire:model="form.default_useful_life_years" type="number" min="1" max="100" placeholder="e.g. 5" />
                        <flux:error name="form.default_useful_life_years" />
                    </flux:field>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">
                    Save changes
                </flux:button>
            </div>

        </form>
    </div>
    </div>
</flux:modal>