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
                    <flux:table.column align="end"><span class="inline-flex items-center gap-1">Free to approve <x-requisition-figure-hint figure="free" /></span></flux:table.column>
                    <flux:table.column align="end" class="w-36">Approve</flux:table.column>
                </flux:table.columns>
                <flux:table.rows>
                    @foreach ($demo['lines'] ?? [] as $line)
                        <flux:table.row :key="'demo-review-line-'.$loop->index">
                            <flux:table.cell>
                                <flux:text variant="strong" class="font-medium">{{ $line['item'] ?? '—' }}</flux:text>
                                <flux:text size="sm">{{ $line['unit'] ?? '' }}</flux:text>
                                <flux:text size="sm" class="mt-1 underline decoration-dotted underline-offset-2">Details</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end" variant="strong">{{ $line['requested'] ?? 0 }}</flux:table.cell>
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

        <flux:fieldset data-tour="approvals.ris">
            <flux:legend>Requisition and Issue Slip</flux:legend>
            <flux:description>Fields marked * are needed to approve. Leave them blank when rejecting.</flux:description>

            <div class="mt-4 space-y-4">
                <div class="field-row grid gap-4 sm:grid-cols-2">
                    <flux:input label="RIS No." class:input="font-mono" :value="$ris['ris_number'] ?? ''" readonly aria-required="true" />
                    <flux:input label="Fund Cluster" :value="$ris['fund_cluster'] ?? ''" readonly aria-required="true" />
                </div>

                <div class="field-row grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <flux:select label="Division" badge="Optional" disabled>
                        <flux:select.option selected>{{ $ris['division'] ?? '' }}</flux:select.option>
                    </flux:select>
                    <flux:select label="Office" badge="Optional" disabled>
                        <flux:select.option selected>{{ $ris['office'] ?? '' }}</flux:select.option>
                    </flux:select>
                    <flux:field>
                        <x-field-label label="Responsibility Center Code" badge="Optional"
                            hint="Suggested from this office's last RIS when there is one." />
                        <flux:input :value="$ris['rc_code'] ?? ''" readonly />
                    </flux:field>
                </div>

                <div class="field-row grid gap-4 sm:grid-cols-3">
                    <flux:input label="Approved By" :value="$ris['approver'] ?? ''" readonly aria-required="true" />
                    <flux:input label="Designation" :value="$ris['approver_designation'] ?? ''" readonly aria-required="true" />
                    <x-date-picker label="Date Approved" disabled :placeholder="$ris['date_approved'] ?? null" required />
                </div>
            </div>
        </flux:fieldset>

        <flux:field>
            <x-field-label label="Remarks" badge="Required when rejecting"
                hint="Optional when approving." />
            <flux:textarea rows="2" readonly />
        </flux:field>

        <flux:separator variant="subtle" />

        <div class="flex flex-wrap items-center justify-between gap-2">
            <flux:button type="button" variant="ghost" size="sm" icon="arrow-path">Fill maximum</flux:button>
            <div class="flex flex-wrap items-center gap-3">
                <flux:button type="button" variant="ghost" icon="x-mark" class="text-red-600! dark:text-red-400!">Reject request</flux:button>
                <flux:separator vertical class="my-1 max-sm:hidden" />
                <flux:button type="button" variant="primary" icon="check" data-tour="approvals.approve">Approve</flux:button>
            </div>
        </div>
    </div>
</flux:modal>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'approvals.review', 'title' => 'Review a request', 'description' => 'Pending requests show a Review button. It opens the request window, ready for your decision.', 'side' => 'left'],
    ['anchor' => 'approvals.lines', 'title' => 'Approve quantities', 'description' => 'Approve all, part or none of each line. Free to approve is what is on hand minus what is already promised to other requests. Open Details on a line to see the figures behind it.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.ris', 'title' => 'RIS header', 'description' => 'Approving needs the RIS number, fund cluster, and who approved it, with their designation and the date. Division and office are optional. These print on the RIS.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.approve', 'title' => 'Approval moves no stock', 'description' => 'Approve asks you to confirm the number of lines and units first. Approving only commits the quantities. Stock leaves the shelves later, at Issuance.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-review'],
]" />
