{{-- Approve or reject a Pending request. Expects the reviewing computed to be set. --}}
@php $reviewing = $this->reviewing; @endphp

<div class="space-y-6" wire:key="review-panel-{{ $reviewing->id }}">
    <flux:table>
        <flux:table.columns>
            <flux:table.column>Item</flux:table.column>
            <flux:table.column align="end">Requested</flux:table.column>
            <flux:table.column align="end">Available*</flux:table.column>
            <flux:table.column align="end">On Hand Now</flux:table.column>
            <flux:table.column align="end">Committed</flux:table.column>
            <flux:table.column align="end">Free</flux:table.column>
            <flux:table.column align="end" class="w-36">Approve</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($reviewing->items as $line)
                @php $stock = $this->stock[$line->inventory_item_id] ?? ['on_hand' => 0, 'committed' => 0, 'free' => 0]; @endphp

                <flux:table.row :key="'review-line-'.$line->id">
                    <flux:table.cell>
                        <flux:text variant="strong" class="font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                        <flux:text size="sm">
                            {{ $line->inventoryItem?->item_code }} · {{ $line->inventoryItem?->unit }}
                        </flux:text>
                    </flux:table.cell>

                    <flux:table.cell align="end" variant="strong">{{ number_format($line->requested_qty) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format($line->available_qty) }}</flux:table.cell>

                    <flux:table.cell align="end">{{ number_format($stock['on_hand']) }}</flux:table.cell>
                    <flux:table.cell align="end">{{ number_format($stock['committed']) }}</flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:text inline :color="$stock['free'] < $line->requested_qty ? 'amber' : null"
                            class="font-medium">
                            {{ number_format($stock['free']) }}
                        </flux:text>
                    </flux:table.cell>
                    <flux:table.cell align="end">
                        <flux:input type="number" size="sm" min="0"
                            max="{{ min($line->requested_qty, $stock['free']) }}"
                            wire:model="approvalForm.approved.{{ $line->id }}"
                            aria-label="Approved quantity for {{ $line->inventoryItem?->name }}" />
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:text size="sm">
        * Stock on hand when the request was submitted.
        Committed = approved for other requests but not yet released. Free = on hand − committed.
    </flux:text>

    <flux:error name="approvalForm.approved" :deep="false" />

    {{-- RIS header: required to approve, ignored when rejecting --}}
    <flux:fieldset>
        <flux:legend>Requisition and Issue Slip</flux:legend>
        <flux:description>Needed to approve. Leave blank when rejecting.</flux:description>

        <div class="mt-4 space-y-4">
            <div class="grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.blur="approvalForm.ris_number" label="RIS No." class:input="font-mono"
                    placeholder="e.g. 26102455" />

                <flux:input wire:model="approvalForm.fund_cluster" label="Fund Cluster"
                    placeholder="e.g. 05 - Internally Generated Funds" />
            </div>

            @if ($this->risPatternMismatch)
                <div class="space-y-3" wire:key="ris-pattern-override" wire:transition>
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.heading>RIS No. doesn't match the usual pattern</flux:callout.heading>
                    <flux:callout.text>
                        Check the number. To save it anyway, say why below. The reason is written to
                        the audit log.
                    </flux:callout.text>
                </flux:callout>

                <flux:textarea wire:model="approvalForm.pattern_override_reason" label="Override Reason" rows="2"
                    placeholder="Why this RIS No. is correct as typed" />
                </div>
            @endif

            @if ($this->areaGroups->isEmpty())
                <flux:callout icon="exclamation-triangle" color="amber">
                    <flux:callout.text>
                        Administrative areas couldn't be loaded, so Division and Office can't be
                        changed right now. Try again later.
                    </flux:callout.text>
                </flux:callout>
            @endif

            <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-searchable-grouped-select wire:model="approvalForm.division_area_id" label="Division"
                    :groups="$this->areaGroups" placeholder="Select an area..."
                    empty-message="No areas found." :disabled="$this->areaGroups->isEmpty()" />

                <x-searchable-grouped-select wire:model.live="approvalForm.office_area_id" label="Office"
                    :groups="$this->areaGroups" placeholder="Select an area..."
                    empty-message="No areas found." :disabled="$this->areaGroups->isEmpty()" />

                <flux:input wire:model="approvalForm.rc_code" label="Responsibility Center Code" badge="Optional"
                    description:trailing="Suggested from this office's last RIS when there is one." />
            </div>

            <div class="grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.blur="approvalForm.approved_by_name" label="Approved By" />

                <flux:input wire:model="approvalForm.approved_by_designation" label="Designation" />

                <x-date-picker wire:model="approvalForm.approved_on" label="Date Approved" />
            </div>

            @if ($this->approverMatchesRequester)
                <flux:callout icon="information-circle" color="sky">
                    <flux:callout.text>
                        The approver has the same name as the requester. You can still approve.
                    </flux:callout.text>
                </flux:callout>
            @endif
        </div>
    </flux:fieldset>

    <flux:textarea wire:model="approvalForm.remarks" label="Remarks" rows="2"
        placeholder="Optional when approving, required when rejecting" />

    <flux:separator variant="subtle" />

    <div class="flex flex-wrap items-center justify-between gap-2">
        <flux:button variant="ghost" size="sm" icon="arrow-path" wire:click="fillMaximum">
            Fill maximum
        </flux:button>

        <div class="flex gap-2">
            <flux:button variant="danger" icon="x-mark" wire:click="reject"
                wire:confirm="Reject request {{ $reviewing->request_number }}? This cannot be undone.">
                Reject
            </flux:button>

            <flux:button variant="primary" icon="check" wire:click="approve">Approve</flux:button>
        </div>
    </div>
</div>
