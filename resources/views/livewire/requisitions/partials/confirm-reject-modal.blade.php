{{-- Reject confirmation (opens on top of the request window). Opened by confirmReject() after the remarks pass. --}}
<flux:modal name="confirm-reject" class="w-[480px] max-w-[95vw]">
    @if ($this->reviewing)
    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg" level="2">Reject this request?</flux:heading>
            <flux:text class="mt-1">
                Request {{ $this->reviewing->request_number }} will be rejected. This can't be undone.
            </flux:text>
        </div>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost" data-autofocus wire:loading.attr="disabled" wire:target="reject">Go back</flux:button>
            </flux:modal.close>

            <flux:button variant="danger" icon="x-mark" wire:click="reject" data-confirm-submit
                wire:loading.attr="disabled" wire:target="reject">
                Reject request
            </flux:button>
        </div>
    </div>
    @endif
</flux:modal>
