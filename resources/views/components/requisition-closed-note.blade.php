{{-- Who closed a request's remaining balance, when and why. Renders nothing for other requests. --}}
@props(['requisition'])

@if ($requisition->wasClosedWithBalance())
    <flux:callout icon="archive-box-x-mark" variant="secondary">
        <flux:callout.heading>
            {{ __('Closed with balance by :name on :date', [
                'name' => $requisition->closedBy?->name ?? '—',
                'date' => $requisition->closed_at->format('M d, Y h:i A'),
            ]) }}
        </flux:callout.heading>
        <flux:callout.text class="whitespace-pre-line">{{ $requisition->close_reason }}</flux:callout.text>
    </flux:callout>
@endif
