{{--
Links out from the request window. Expects $opened. Only what exists is listed: issuances (their
numbers, loaded on the release and summary panels), ICS/PAR documents, and the audit entries.
The RIS print button is in the window's header.
--}}
@php
    $issuances = $opened->relationLoaded('stockIssuances') ? $opened->stockIssuances : collect();
    $documents = $this->propertyDocuments;
@endphp

<div class="space-y-3" wire:key="related-records-{{ $opened->id }}">
    <flux:heading>Related records</flux:heading>

    @if ($issuances->isNotEmpty())
        <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
            <flux:text size="sm" class="w-24 shrink-0">Issuances</flux:text>
            @foreach ($issuances as $issuance)
                <flux:link class="text-sm" wire:navigate wire:key="related-issuance-{{ $issuance->id }}"
                    :href="route('monitoring.transaction-history', ['search' => $issuance->issuance_number, 'range' => 'all'])">
                    {{ $issuance->issuance_number }}
                </flux:link>
            @endforeach
        </div>
    @endif

    @if ($documents->isNotEmpty())
        <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
            <flux:text size="sm" class="w-24 shrink-0">ICS / PAR</flux:text>
            @foreach ($documents as $document)
                <span class="inline-flex items-center gap-1.5" wire:key="related-document-{{ $document->id }}">
                    <flux:link class="text-sm" wire:navigate
                        :href="route('property-management.'.$document->type->value, ['open' => $document->id])">
                        {{ $document->label() }}
                    </flux:link>
                    @if ($document->status)
                        <flux:badge size="sm" :color="$document->status->color()">{{ $document->status->label() }}</flux:badge>
                    @endif
                </span>
            @endforeach
        </div>
    @endif

    <div class="flex flex-wrap items-baseline gap-x-4 gap-y-1">
        <flux:text size="sm" class="w-24 shrink-0">History</flux:text>
        <flux:link class="text-sm" wire:navigate :href="route('monitoring.audit-logs', ['subject' => 'requisition:'.$opened->id])">
            Audit log entries
        </flux:link>
    </div>
</div>
