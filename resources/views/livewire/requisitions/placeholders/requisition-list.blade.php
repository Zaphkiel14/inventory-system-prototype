{{-- Placeholder for the deferred RequisitionList component. Mirrors livewire/requisitions/requisition-list.blade.php. --}}
<flux:card variant="default">
    <span class="sr-only" role="status">Loading requisitions…</span>

    <flux:skeleton.group animate="pulse">
        <div class="mb-4">
            <flux:heading size="xl" level="2">Requisitions</flux:heading>
            <flux:text class="mt-1">
                Review requests, release approved quantities and print the RIS. Only a release moves stock, drawn FEFO for items with an expiry date and FIFO for everything else.
            </flux:text>
        </div>

        <div class="mb-3 flex gap-2 overflow-hidden p-1 sm:flex-wrap" aria-hidden="true">
            @for ($i = 0; $i < 8; $i++)
                <flux:skeleton class="h-8 w-24 shrink-0 rounded-lg" />
            @endfor
        </div>

        <div class="mb-4" aria-hidden="true">
            <flux:skeleton class="h-8 w-full rounded-lg" />
        </div>

        <x-skeleton.table-rows :rows="10" :columns="7" />
    </flux:skeleton.group>
</flux:card>
