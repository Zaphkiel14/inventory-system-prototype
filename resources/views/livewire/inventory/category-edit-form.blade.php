<flux:modal name="edit-category" class="md:w-[600px]">
    <div class="space-y-6">

        {{-- Header --}}
        <div>
            <flux:heading size="lg" level="2">Edit inventory category</flux:heading>
            <flux:text class="mt-1">
                Change the name, description or status of this category.
            </flux:text>
        </div>

        {{-- Form --}}
        <form wire:submit="update" class="space-y-4">
            <flux:input wire:model="form.name" label="Category Name" placeholder="Enter category name" required />

            <flux:textarea wire:model="form.description" label="Description" badge="Optional" />

            <flux:field variant="inline">
                <flux:checkbox wire:model="form.is_active" />
                <x-field-label label="Active"
                    hint="Category can be assigned to items." />
                <flux:error name="form.is_active" />
            </flux:field>

            {{-- Footer --}}
            <div class="flex justify-end gap-2 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">
                        Cancel
                    </flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="primary">
                    Save changes
                </flux:button>
            </div>
        </form>
    </div>
</flux:modal>
