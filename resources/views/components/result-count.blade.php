{{-- Announces how many records match after searching or filtering. The element stays put so the change is read. --}}
@props(['total'])

<div role="status" class="sr-only">{{ number_format($total) }} {{ $total === 1 ? 'result' : 'results' }}</div>
