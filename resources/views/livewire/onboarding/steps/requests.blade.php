{{-- Replica of livewire/requisitions/requests.blade.php, fed by $demo. Read-only: no wire: actions. --}}
<flux:card variant="default">
    <div class="mb-4">
        <flux:heading size="xl" level="2">Requisition Requests</flux:heading>
        <flux:text class="mt-1">
            Requests submitted from the public welcome page. They go to approval, then approved quantities are released at issuance.
        </flux:text>
    </div>

    <div class="mb-4 flex flex-col gap-2 md:flex-row md:items-center">
        <div class="md:flex-1">
            <flux:input aria-label="Search requests" icon="magnifying-glass" size="sm"
                placeholder="Search request / tracking no., purpose, item, requester, designation" />
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <flux:select aria-label="Filter by status" size="sm" class="md:w-48" data-tour="requests.status-filter">
                <flux:select.option value="">All statuses</flux:select.option>
                @foreach (\App\Enums\RequisitionStatus::cases() as $option)
                    <flux:select.option value="{{ $option->value }}">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table data-tour="requests.table">
        <flux:table.columns>
            <flux:table.column>Request No.</flux:table.column>
            <flux:table.column>Submitted</flux:table.column>
            <flux:table.column>Requested By</flux:table.column>
            <flux:table.column>Purpose</flux:table.column>
            <flux:table.column align="end">Items</flux:table.column>
            <flux:table.column align="end">Total Qty</flux:table.column>
            <flux:table.column>Status</flux:table.column>
            <flux:table.column></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($demo['rows'] ?? [] as $row)
                <flux:table.row :key="'demo-request-'.$loop->index">
                    <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">
                        <span @if ($loop->first) data-tour="requests.number" @endif>{{ $row['request_number'] ?? '' }}</span>
                    </flux:table.cell>
                    <flux:table.cell class="whitespace-nowrap">
                        {{ $row['submitted'] ?? '' }}
                        @if (! empty($row['submitted_time']))
                            <flux:text size="sm">{{ $row['submitted_time'] }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell>
                        {{ $row['requested_by'] ?? '' }}
                        @if (! empty($row['office']))
                            <flux:text size="sm" class="max-w-56 truncate">{{ $row['office'] }}</flux:text>
                        @endif
                    </flux:table.cell>
                    <flux:table.cell class="max-w-64">
                        <flux:text class="truncate">{{ $row['purpose'] ?? '' }}</flux:text>
                    </flux:table.cell>
                    <flux:table.cell align="end">{{ $row['items'] ?? 0 }}</flux:table.cell>
                    <flux:table.cell align="end">{{ $row['total_qty'] ?? 0 }}</flux:table.cell>
                    <flux:table.cell>
                        <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'"
                            :data-tour="$loop->first ? 'requests.status' : null">
                            {{ $row['status_label'] ?? '' }}
                        </flux:badge>
                    </flux:table.cell>
                    <flux:table.cell align="end" class="whitespace-nowrap">
                        <flux:button type="button" size="xs" variant="ghost" icon="printer" aria-label="Print RIS"
                            :data-tour="$loop->first ? 'requests.print' : null" />
                        <flux:button type="button" size="xs" variant="ghost" icon="eye"
                            :data-tour="$loop->first ? 'requests.view' : null">View</flux:button>
                    </flux:table.cell>
                </flux:table.row>
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'requests.table', 'title' => 'Requests from offices', 'description' => 'Offices submit requests through the public portal without signing in. Each one lands here as Pending.', 'side' => 'top'],
    ['anchor' => 'requests.number', 'title' => 'Request number', 'description' => 'Every request gets a number and a tracking code. The requester uses the tracking code to follow it on the portal.'],
    ['anchor' => 'requests.status', 'title' => 'Status', 'description' => 'A request moves from Pending to Approved, then Partially Issued or Issued. It can also be rejected or cancelled.'],
    ['anchor' => 'requests.view', 'title' => 'View and print', 'description' => 'Open a request to see its lines, or print its Requisition and Issue Slip (RIS).', 'side' => 'left'],
]" />
