{{-- Names and reasons are typed by people, so they are shown as plain text, never as Markdown. --}}
@php($format = 'M d, Y h:i A')
@php($closed = $requisition->wasClosedWithBalance())
@php($statusLabel = $closed ? 'Closed with balance' : $status->label())
<x-mail::message :logo="\App\Support\MailLogo::src($message ?? null)">
<x-slot:preheader>Your request {{ $requisition->request_number }} is now {{ $statusLabel }}.</x-slot:preheader>
# Hello {{ \App\Support\MailMarkdown::text($requisition->requester_name) }},

Your request **{{ $requisition->request_number }}** is now: **{{ $statusLabel }}**.
@if ($closed)

The remaining items will not be released.

**Reason:** {{ \App\Support\MailMarkdown::text($requisition->close_reason) }}
@endif
@if (filled($remarks))

**Approver remarks:** {{ \App\Support\MailMarkdown::text($remarks) }}
@endif

Tracking code: {{ $requisition->tracking_code }}  
Submitted: {{ $requisition->submitted_at->format($format) }}
@if ($decidedAt)  
Decided: {{ $decidedAt->format($format) }}
@endif
@if ($releasedAt)  
Last released: {{ $releasedAt->format($format) }}
@endif

<x-mail::table>
| Item | Requested | Approved | Released |
| :--- | ---: | ---: | ---: |
@foreach ($requisition->items as $item)
| {{ \App\Support\MailMarkdown::text($item->inventoryItem?->name ?? 'Item') }}@if (filled($item->inventoryItem?->unit)) ({{ \App\Support\MailMarkdown::text($item->inventoryItem->unit) }})@endif | {{ number_format($item->requested_qty) }} | {{ $item->approved_qty === null ? '-' : number_format($item->approved_qty) }} | {{ number_format($item->released_qty) }} |
@endforeach
</x-mail::table>

<x-mail::button :url="$trackUrl">
Track your request
</x-mail::button>

Thanks,<br>
{{ config('app.full_name') }}
</x-mail::message>
