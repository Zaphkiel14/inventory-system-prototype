{{--
Header of the demo request window, mirroring requisitions/partials/detail-modal.blade.php.
Expects: $row (request_number, requested_by, submitted, status_label, status_color, supervisor,
office, purpose).
--}}
<div class="pr-8">
    <div class="flex flex-wrap items-center gap-2">
        <flux:heading size="lg">{{ $row['request_number'] ?? '' }}</flux:heading>
        <flux:badge size="sm" :color="$row['status_color'] ?? 'zinc'">{{ $row['status_label'] ?? '' }}</flux:badge>
        <flux:button type="button" size="xs" icon="printer" class="sm:ms-auto">Print RIS</flux:button>
    </div>
    <flux:text class="mt-1">
        Submitted by {{ $row['requested_by'] ?? '—' }} on {{ $row['submitted'] ?? '' }}
    </flux:text>
</div>

<dl class="grid gap-4 sm:grid-cols-3">
    <div>
        <flux:text size="sm">Immediate supervisor</flux:text>
        <flux:text variant="strong">{{ $row['supervisor'] ?? '—' }}</flux:text>
    </div>
    <div class="sm:col-span-2">
        <flux:text size="sm">Requesting Area</flux:text>
        <flux:text variant="strong">{{ $row['office'] ?? '—' }}</flux:text>
    </div>
    <div class="sm:col-span-3">
        <flux:text size="sm">Purpose</flux:text>
        <flux:text variant="strong">{{ $row['purpose'] ?? '' }}</flux:text>
    </div>
</dl>
