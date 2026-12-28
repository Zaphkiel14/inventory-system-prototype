{{--
Demo copy of the Requisitions page (livewire/requisitions/requisition-list.blade.php) with its status
chips and one sample row. Read-only: no wire: actions.
Expects: $row (request_number, purpose, requested_by, office, submitted, items, status_label,
status_color), $status (RequisitionStatus of the row). Optional: $modal (demo modal the row action
opens), $anchors (element => data-tour name, for chips, table, number, status and action).
--}}
@php
    $anchors ??= [];
    $modal ??= null;
    $action = match (true) {
        $status === \App\Enums\RequisitionStatus::Pending => ['label' => 'Review', 'icon' => 'clipboard-document-check', 'variant' => 'primary'],
        in_array($status, \App\Livewire\Forms\IssuancesForm::RELEASABLE, true) => ['label' => 'Release', 'icon' => 'truck', 'variant' => 'primary'],
        default => ['label' => 'View', 'icon' => 'eye', 'variant' => 'ghost'],
    };
    $chips = ['action' => 'Needs action'];

    foreach ([
        \App\Enums\RequisitionStatus::Pending,
        \App\Enums\RequisitionStatus::Approved,
        \App\Enums\RequisitionStatus::PartiallyIssued,
        \App\Enums\RequisitionStatus::Issued,
        \App\Enums\RequisitionStatus::Rejected,
        \App\Enums\RequisitionStatus::Cancelled,
    ] as $case) {
        $chips[$case->value] = $case->label();
    }

    $chips['all'] = 'All';
@endphp

<flux:card variant="default">
    <div class="mb-4">
        <flux:heading size="xl" level="2">Requisitions</flux:heading>
        <flux:text class="mt-1">
            Review requests, release approved quantities and print the RIS. Only a release moves stock, drawn FEFO for items with an expiry date and FIFO for everything else.
        </flux:text>
    </div>

    <div class="-mx-1 mb-3 flex gap-2 overflow-x-auto p-1 sm:flex-wrap sm:overflow-visible"
        data-tour="{{ $anchors['chips'] ?? '' }}">
        @foreach ($chips as $value => $label)
            <x-requisition-status-chip :value="$value" :label="$label" :active="$value === 'action'"
                :count="in_array($value, ['action', 'all', $status->value], true) ? 1 : 0" />
        @endforeach
    </div>

    <div class="mb-4">
        <flux:input aria-label="Search requests" icon="magnifying-glass" size="sm"
            placeholder="Search request / tracking / issuance no., purpose, item, requester, requesting area, receiver" />
    </div>

    <flux:table :data-tour="$anchors['table'] ?? null">
        <flux:table.columns>
            <flux:table.column sortable>Request No.</flux:table.column>
            <flux:table.column sortable>Requested By</flux:table.column>
            <flux:table.column sortable>Status</flux:table.column>
            <flux:table.column sortable>Submitted</flux:table.column>
            <flux:table.column align="end">Items</flux:table.column>
            <flux:table.column><span class="sr-only">Actions</span></flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            <flux:table.row>
                <flux:table.cell variant="strong" class="whitespace-nowrap font-medium">
                    <span data-tour="{{ $anchors['number'] ?? '' }}">{{ $row['request_number'] ?? '' }}</span>
                    <flux:text size="sm" class="max-w-56 truncate font-normal">{{ $row['purpose'] ?? '' }}</flux:text>
                </flux:table.cell>
                <flux:table.cell>
                    {{ $row['requested_by'] ?? '' }}
                    <flux:text size="sm" class="max-w-56 truncate">{{ $row['office'] ?? '' }}</flux:text>
                </flux:table.cell>
                <flux:table.cell>
                    <span data-tour="{{ $anchors['status'] ?? '' }}">
                        <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
                    </span>
                </flux:table.cell>
                <flux:table.cell class="whitespace-nowrap">{{ $row['submitted'] ?? '' }}</flux:table.cell>
                <flux:table.cell align="end">{{ $row['items'] ?? 0 }}</flux:table.cell>
                <flux:table.cell align="end" class="whitespace-nowrap">
                    <flux:button type="button" size="xs" variant="ghost" icon="printer" aria-label="Print RIS" />
                    <flux:button type="button" size="xs" :variant="$action['variant']" :icon="$action['icon']"
                        :data-tour="$anchors['action'] ?? null"
                        x-on:click="{{ $modal ? '$flux.modal(\''.$modal.'\').show()' : '' }}">
                        {{ $action['label'] }}
                    </flux:button>
                </flux:table.cell>
            </flux:table.row>
        </flux:table.rows>
    </flux:table>
</flux:card>
