{{-- Close remaining balance (replaces the request window). --}}
<flux:modal name="close-balance" class="w-[520px] max-w-[95vw]" :dismissible="false" :escapable="false">
    @if ($closing = $this->closing)
        <form wire:submit="closeRemaining" class="space-y-6" wire:key="close-balance-{{ $closing->id }}">
            <div class="pr-8">
                <flux:heading size="lg" level="2">Close the balance of {{ $closing->request_number }}?</flux:heading>
                <flux:text class="mt-1">Requested by {{ $closing->requester_name }}</flux:text>
            </div>

            <flux:callout icon="exclamation-triangle" color="amber">
                <flux:callout.text>
                    The remaining quantities will be released back to free stock. No stock is issued. This can't be undone.
                </flux:callout.text>
            </flux:callout>

            <div class="divide-y divide-zinc-800/10 rounded-lg border border-zinc-800/10 dark:divide-white/10 dark:border-white/10">
                @foreach ($closing->items->where('outstanding_qty', '>', 0) as $line)
                    <div class="flex items-start justify-between gap-4 px-4 py-3" wire:key="close-line-{{ $line->id }}">
                        <flux:text variant="strong" class="min-w-0 font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                        <flux:text class="shrink-0 tabular-nums">
                            {{ number_format($line->outstanding_qty) }} {{ $line->inventoryItem?->unit }} outstanding
                        </flux:text>
                    </div>
                @endforeach
            </div>

            <flux:field>
                <x-field-label label="Reason"
                    hint="The requester sees this in the email and on the tracking page." />
                <flux:textarea wire:model="releaseForm.close_reason" rows="3" maxlength="1000" aria-required="true" />
                <flux:error name="releaseForm.close_reason" />
            </flux:field>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost" type="button">Cancel</flux:button>
                </flux:modal.close>

                <flux:button type="submit" variant="danger" wire:loading.attr="disabled" wire:target="closeRemaining">
                    Close balance
                </flux:button>
            </div>
        </form>
    @endif
</flux:modal>
