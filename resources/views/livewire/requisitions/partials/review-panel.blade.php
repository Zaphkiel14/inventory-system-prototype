{{-- Approve or reject a Pending request. Expects the reviewing computed to be set. --}}
@php $reviewing = $this->reviewing; @endphp

<div class="space-y-6" wire:key="review-panel-{{ $reviewing->id }}"
    data-focus-first-invalid="confirmApprove confirmReject approve reject">
    <flux:table class="stack-table">
        <flux:table.columns>
            <flux:table.column>Item</flux:table.column>
            <flux:table.column align="end">Requested</flux:table.column>
            <flux:table.column align="end">Free to approve</flux:table.column>
            <flux:table.column align="end" class="w-36"><span class="required-mark">Approve</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($reviewing->items as $line)
                @php $stock = $this->stock[$line->inventory_item_id] ?? ['on_hand' => 0, 'committed' => 0, 'free' => 0]; @endphp

                <flux:table.row :key="'review-line-'.$line->id">
                    <flux:table.cell>
                        <div x-data="{ details: false }">
                            <flux:text variant="strong" class="font-medium">{{ $line->inventoryItem?->name ?? '—' }}</flux:text>
                            <flux:text size="sm">
                                {{ $line->inventoryItem?->item_code }} · {{ $line->inventoryItem?->unit }}
                            </flux:text>

                            <button type="button" x-on:click="details = ! details" :aria-expanded="details"
                                class="mt-1 inline-flex items-center gap-1 rounded-sm text-xs font-medium text-zinc-500 underline decoration-dotted underline-offset-2 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-accent dark:text-zinc-400 dark:hover:text-white">
                                <flux:icon.chevron-right variant="micro" class="size-3 transition-transform" x-bind:class="details && 'rotate-90'" />
                                <span x-text="details ? 'Hide details' : 'Details'">Details</span>
                            </button>

                            <dl x-show="details" x-cloak class="mt-2 space-y-1 text-xs text-zinc-600 dark:text-zinc-300">
                                <div class="flex justify-between gap-4">
                                    <dt>On hand now</dt>
                                    <dd class="font-medium tabular-nums">{{ number_format($stock['on_hand']) }}</dd>
                                </div>
                                <div class="flex justify-between gap-4">
                                    <dt>Committed to other requests</dt>
                                    <dd class="font-medium tabular-nums">{{ number_format($stock['committed']) }}</dd>
                                </div>
                                <div class="flex justify-between gap-4">
                                    <dt>On hand when this was submitted</dt>
                                    <dd class="font-medium tabular-nums">{{ number_format($line->available_qty) }}</dd>
                                </div>
                            </dl>
                            <p x-show="details" x-cloak class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                                Committed means approved for other requests but not yet released.
                                Free to approve = on hand now − committed.
                            </p>
                        </div>
                    </flux:table.cell>

                    <flux:table.cell align="end" variant="strong">{{ number_format($line->requested_qty) }}</flux:table.cell>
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
                            aria-label="Approved quantity for {{ $line->inventoryItem?->name }}" aria-required="true" />
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>

    <flux:error name="approvalForm.approved" :deep="false" />

    {{-- RIS header: required to approve, ignored when rejecting --}}
    <flux:fieldset>
        <flux:legend>Requisition and Issue Slip</flux:legend>
        <flux:description>Fields marked * are needed to approve. Leave them blank when rejecting.</flux:description>

        <div class="mt-4 space-y-4">
            <div class="field-row grid gap-4 sm:grid-cols-2">
                <flux:input wire:model.blur="approvalForm.ris_number" label="RIS No." class:input="font-mono"
                    placeholder="e.g. 26102455" aria-required="true" />

                <flux:input wire:model="approvalForm.fund_cluster" label="Fund Cluster"
                    placeholder="e.g. 05 - Internally Generated Funds" aria-required="true" />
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

                <flux:textarea wire:model="approvalForm.pattern_override_reason" label="Override reason" rows="2"
                    placeholder="Why this RIS No. is correct as typed" aria-required="true" />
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

            <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <x-searchable-grouped-select wire:model="approvalForm.division_area_id" label="Division" badge="Optional"
                    :groups="$this->areaGroups" placeholder="Select an area..."
                    empty-message="No areas found." :disabled="$this->areaGroups->isEmpty()" />

                <x-searchable-grouped-select wire:model.live="approvalForm.office_area_id" label="Office" badge="Optional"
                    :groups="$this->areaGroups" placeholder="Select an area..."
                    empty-message="No areas found." :disabled="$this->areaGroups->isEmpty()" />

                <flux:field>
                    <x-field-label label="Responsibility Center Code" badge="Optional"
                        hint="Suggested from this office's last RIS when there is one." />
                    <flux:input wire:model="approvalForm.rc_code" />
                    <flux:error name="approvalForm.rc_code" />
                </flux:field>
            </div>

            <div class="field-row grid gap-4 sm:grid-cols-3">
                <flux:input wire:model.blur="approvalForm.approved_by_name" label="Approved By" aria-required="true" />

                <flux:input wire:model="approvalForm.approved_by_designation" label="Designation" aria-required="true" />

                <x-date-picker wire:model="approvalForm.approved_on" label="Date Approved" required />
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

    <flux:field>
        <x-field-label label="Remarks" badge="Required when rejecting"
            hint="Optional when approving." />
        <flux:textarea wire:model="approvalForm.remarks" rows="2" />
        <flux:error name="approvalForm.remarks" />
    </flux:field>

    <flux:separator variant="subtle" />

    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-3">
        <flux:button variant="ghost" size="sm" icon="arrow-path" wire:click="fillMaximum">
            Fill maximum
        </flux:button>

        <div class="flex flex-wrap items-center gap-3">
            <flux:button variant="ghost" icon="x-mark" class="text-red-600! dark:text-red-400!" wire:click="confirmReject"
                data-focus-return="confirm-reject">
                Reject request
            </flux:button>

            <flux:separator vertical class="my-1 max-sm:hidden" />

            <flux:button variant="primary" icon="check" wire:click="confirmApprove" data-focus-return="confirm-approve">
                Approve
            </flux:button>
        </div>
    </div>
</div>
