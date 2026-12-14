{{-- The single Requisitions page as a new request lands on it, fed by $demo. Read-only: no wire: actions. --}}
@php $row = ($demo['rows'] ?? [])[0] ?? []; @endphp

@include('livewire.onboarding.partials.requisition-list', [
    'row' => $row,
    'status' => \App\Enums\RequisitionStatus::Pending,
    'anchors' => ['chips' => 'requests.status-filter', 'table' => 'requests.table', 'number' => 'requests.number', 'status' => 'requests.status', 'action' => 'requests.view'],
])

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'requests.status-filter', 'title' => 'Filter by status', 'description' => 'One page holds every request. Needs action is what is waiting on you; each chip shows its count and filters the list.', 'side' => 'bottom'],
    ['anchor' => 'requests.table', 'title' => 'Requests from offices', 'description' => 'Offices submit requests through the public portal without signing in. Each one lands here as Pending.', 'side' => 'top'],
    ['anchor' => 'requests.number', 'title' => 'Request number', 'description' => 'Every request gets a number and a tracking code. The requester uses the tracking code to follow it on the portal.'],
    ['anchor' => 'requests.status', 'title' => 'Status', 'description' => 'A request moves from Pending to Approved, then Partially Issued or Issued. It can also be rejected or cancelled.'],
    ['anchor' => 'requests.view', 'title' => 'One button per stage', 'description' => 'The row button matches the status: Review, Release or View. All open the same request window.', 'side' => 'left'],
]" />
