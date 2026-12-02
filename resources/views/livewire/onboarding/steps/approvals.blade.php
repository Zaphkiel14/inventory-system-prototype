{{-- Replica of livewire/requisitions/approvals.blade.php (list) plus its review modal (with the RIS header)
     as a demo <flux:modal>. Fed by $demo. Read-only: no wire: actions, nothing submits. --}}
@php
    $first = ($demo['rows'] ?? [])[0] ?? [];
    $ris = $demo['ris'] ?? [];
@endphp

<div class="space-y-6">
    <flux:card variant="default">
        <div class="mb-4">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="xl" level="2">Requisition Approvals</flux:heading>
                <flux:badge size="sm" color="amber">1 pending</flux:badge>
            </div>
            <flux:text class="mt-1">
                Review requests and decide how much of each item may be dispensed. Approved quantities move to issuance.
            </flux:text>
        </div>

        <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search requests" icon="magnifying-glass" size="sm"
                    placeholder="Search request no., purpose, item, requester" />
            </div>
            <flux:select aria-label="Filter by status" size="sm" class="md:w-48">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Enums\RequisitionStatus::cases() as $option)
                    <flux:select.option value="{{ $option->value }}" :selected="$option === \App\Enums\RequisitionStatus::Pending">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <flux:table data-tour="approvals.table">
            <flux:table.columns>
                <flux:table.column>Request No.</flux:table.column>
                <flux:table.column>Submitted</flux:table.column>
                <flux:table.column>Requested By</flux:table.column>
                <flux:table.column>Purpose</flux:table.column>
                <flux:table.column align="end">Items</flux:table.column>
                <flux:table.column align="end">Requested</flux:table.column>
                <flux:table.column align="end">Approved</flux:table.column>
                <flux:table.column>Status</flux:table.column>
                <flux:table.column>Decided By</flux:table.column>
                <flux:table.column></flux:table.column>
            </flux:table.columns>

            <flux:table.rows>
                @foreach ($demo['rows'] ?? [] as $row)
                    <flux:table.row :key="'demo-approval-'.$loop->index">
                        <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">{{ $row['request_number'] ?? '' }}</flux:table.cell>
                        <flux:table.cell class="whitespace-nowrap">
                            {{ $row['submitted'] ?? '' }}
                            @if (! empty($row['submitted_ago']))
                                <flux:text size="sm">{{ $row['submitted_ago'] }}</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell>{{ $row['requested_by'] ?? '' }}</flux:table.cell>
                        <flux:table.cell class="max-w-64">
                            <flux:text class="truncate">{{ $row['purpose'] ?? '' }}</flux:text>
                        </flux:table.cell>
                        <flux:table.cell align="end">{{ $row['items'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $row['requested'] ?? 0 }}</flux:table.cell>
                        <flux:table.cell align="end">{{ $row['approved'] ?? '—' }}</flux:table.cell>
                        <flux:table.cell>
                            <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
                        </flux:table.cell>
                        <flux:table.cell>
                            @if (! empty($row['decided_by']))
                                {{ $row['decided_by'] }}
                            @else
                                <flux:text inline>—</flux:text>
                            @endif
                        </flux:table.cell>
                        <flux:table.cell align="end" class="whitespace-nowrap">
                            <flux:button type="button" size="xs" variant="ghost" icon="printer" aria-label="Print RIS" />
                            <flux:button type="button" size="xs" variant="primary" icon="clipboard-document-check"
                                :data-tour="$loop->first ? 'approvals.review' : null"
                                x-on:click="$flux.modal('demo-review').show()">Review</flux:button>
                        </flux:table.cell>
                    </flux:table.row>
                @endforeach
            </flux:table.rows>
        </flux:table>
    </flux:card>

</div>

{{-- Replica of the review modal (livewire/requisitions/approvals.blade.php, "review-request"), for a pending request.
     Opened by Review or by the tour. No <form>, no submit: fields are read-only and Reject / Approve are inert. --}}
<flux:modal name="demo-review" class="w-[1000px] max-w-[95vw]" :dismissible="false">
    <div class="space-y-6">
        <div class="pr-8">
            <div class="flex flex-wrap items-center gap-2">
                <flux:heading size="lg">{{ $first['request_number'] ?? '' }}</flux:heading>
                <flux:badge size="sm" :color="$first['status_color'] ?? 'zinc'">{{ $first['status_label'] ?? '' }}</flux:badge>
            </div>
            <flux:text class="mt-1">
                Submitted by {{ $first['requested_by'] ?? '—' }} on {{ $first['submitted'] ?? '' }}
            </flux:text>
        </div>

        <dl class="grid gap-4 sm:grid-cols-3">
            <div>
                <flux:text size="sm">Immediate supervisor</flux:text>
                <flux:text variant="strong">{{ $first['supervisor'] ?? '—' }}</flux:text>
            </div>
            <div class="sm:col-span-2">
                <flux:text size="sm">Designation</flux:text>
                <flux:text variant="strong">{{ $ris['office'] ?? '—' }}</flux:text>
            </div>
            <div class="sm:col-span-3">
                <flux:text size="sm">Purpose</flux:text>
                <flux:text variant="strong">{{ $first['purpose'] ?? '' }}</flux:text>
            </div>
        </dl>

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
    ['anchor' => 'approvals.review', 'title' => 'Review a request', 'description' => 'Pending requests show a Review button. Open it to decide what to commit.', 'side' => 'left'],
    ['anchor' => 'approvals.lines', 'title' => 'Approve quantities', 'description' => 'Approve all, part or none of each line. Free is what is on hand minus what is already promised to other requests.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.ris', 'title' => 'RIS header', 'description' => 'Approving records the RIS number, fund cluster, division and office, and who approved it. These print on the RIS.', 'side' => 'top', 'modal' => 'demo-review'],
    ['anchor' => 'approvals.approve', 'title' => 'Approval moves no stock', 'description' => 'Approving only commits the quantities. Stock leaves the shelves later, at Issuance.', 'side' => 'top', 'align' => 'end', 'modal' => 'demo-review'],
]" />
