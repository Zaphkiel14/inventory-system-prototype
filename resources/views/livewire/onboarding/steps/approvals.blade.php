{{-- The Requisitions page with a pending request, plus the request window on its review panel as a demo
     <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php
    $ris = $demo['ris'] ?? [];
    $row = (($demo['rows'] ?? [])[0] ?? []) + (\App\Support\Onboarding\DemoScenario::requests()['rows'][0] ?? []);
@endphp

<div class="space-y-6">
    @include('livewire.onboarding.partials.requisition-list', [
        'row' => $row,
        'status' => \App\Enums\RequisitionStatus::Pending,
        'modal' => 'demo-review',
        'anchors' => ['table' => 'approvals.table', 'action' => 'approvals.review'],
    ])
</div>

{{-- Opened by Review or by the tour. No <form>, no submit: fields are read-only and Reject / Approve are inert. --}}
<flux:modal name="demo-review" class="w-[1000px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        @include('livewire.onboarding.partials.requisition-header', ['row' => ['office' => $ris['office'] ?? null] + $row])

        <div data-tour="approvals.lines">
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
                    @foreach ($demo['lines'] ?? [] as $line)
                        <flux:table.row :key="'demo-review-line-'.$loop->index">
                            <flux:table.cell>
                                <flux:text variant="strong" class="font-medium">{{ $line['item'] ?? '—' }}</flux:text>
                                <flux:text size="sm">{{ $line['unit'] ?? '' }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end" variant="strong">{{ $line['requested'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line['stock_available'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">{{ $line['stock_available'] ?? 0 }}</flux:table.cell>
                            <flux:table.cell align="end">0</flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:text inline class="font-medium">{{ $line['stock_available'] ?? 0 }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <flux:input size="sm" :value="$line['approved'] ?? ''" readonly
                                    aria-label="Approved quantity" />
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </div>

        <flux:text size="sm">
            * Stock on hand when the request was submitted.
            Committed = approved for other requests but not yet released. Free = on hand − committed.
        </flux:text>

        <flux:fieldset data-tour="approvals.ris">
            <flux:legend>Requisition and Issue Slip</flux:legend>
            <flux:description>Needed to approve. Leave blank when rejecting.</flux:description>

            <div class="mt-4 space-y-4">
                <div class="grid gap-4 sm:grid-cols-2">
                    <flux:input label="RIS No." class:input="font-mono" :value="$ris['ris_number'] ?? ''" readonly />
                    <flux:input label="Fund Cluster" :value="$ris['fund_cluster'] ?? ''" readonly />
                </div>

                <div class="grid grid-cols-1 items-start gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <flux:select label="Division" disabled>
                        <flux:select.option selected>{{ $ris['division'] ?? '' }}</flux:select.option>
                    </flux:select>
                    <flux:select label="Office" disabled>
                        <flux:select.option selected>{{ $ris['office'] ?? '' }}</flux:select.option>
                    </flux:select>
                    <flux:input label="Responsibility Center Code" badge="Optional" :value="$ris['rc_code'] ?? ''" readonly
                        description:trailing="Suggested from this office's last RIS when there is one." />
                </div>

                <div class="grid gap-4 sm:grid-cols-3">
                    <flux:input label="Approved By" :value="$ris['approver'] ?? ''" readonly />
                    <flux:input label="Designation" :value="$ris['approver_designation'] ?? ''" readonly />
                    <x-date-picker label="Date Approved" disabled :placeholder="$ris['date_approved'] ?? null" />
                </div>
            </div>
        </flux:fieldset>

        <flux:textarea label="Remarks" rows="2" readonly placeholder="Optional when approving, required when rejecting" />

        <flux:separator variant="subtle" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:button type="button" variant="ghost" size="sm" icon="arrow-path">Fill maximum</flux:button>
            <div class="flex gap-2">
                <flux:button type="button" variant="danger" icon="x-mark">Reject</flux:button>
                <flux:button type="button" variant="primary" icon="check" data-tour="approvals.approve">Approve</flux:button>
            </div>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'approvals.review', 'title' => 'Review a request', 'description' => 'Pending requests show a Review button. It opens the request window, ready for your decision.', 'side' => 'left'],
    ['anchor' => 'approvals.lines', 'title' => 'Approve quantities', 'description' => 'Approve all, part or none of each line. Free is what is on hand minus what is already promised to other requests.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.ris', 'title' => 'RIS header', 'description' => 'Approving records the RIS number, fund cluster, division and office, and who approved it. These print on the RIS.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.approve', 'title' => 'Approval moves no stock', 'description' => 'Approving only commits the quantities. Stock leaves the shelves later, at Issuance.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-review'],
]" />
