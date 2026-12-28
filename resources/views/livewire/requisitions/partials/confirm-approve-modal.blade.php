{{-- Approve confirmation (opens on top of the request window). Opened by confirmApprove() after validation passes. --}}
<flux:modal name="confirm-approve" class="w-[480px] max-w-[95vw]">
    @if ($this->reviewing)
    @php
        $summary = $this->approvalSummary;
        $lineWord = $summary['lines'] === 1 ? 'line' : 'lines';
        $unitWord = $summary['units'] === 1 ? 'unit' : 'units';
    @endphp

    <div class="space-y-6">
        <div class="pr-8">
            <flux:heading size="lg" level="2">
                Approve {{ number_format($summary['lines']) }} {{ $lineWord }} ({{ number_format($summary['units']) }} {{ $unitWord }})?
            </flux:heading>
            <flux:text class="mt-1">Nothing leaves stock until it is released.</flux:text>
        </div>

        @if ($summary['reduced'] > 0)
            <flux:callout icon="information-circle" color="amber">
                <flux:callout.text>
                    {{ number_format($summary['reduced']) }} {{ $summary['reduced'] === 1 ? 'line is' : 'lines are' }}
                    approved for less than requested.
                </flux:callout.text>
            </flux:callout>
        @endif

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost" data-autofocus wire:loading.attr="disabled" wire:target="approve">Go back</flux:button>
            </flux:modal.close>

            <flux:button variant="primary" icon="check" wire:click="approve" data-confirm-submit
                wire:loading.attr="disabled" wire:target="approve">
                Approve request
            </flux:button>
        </div>
    </div>
    @endif
</flux:modal>
