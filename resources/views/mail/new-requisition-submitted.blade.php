{{-- The requester types these values on the public form, so Markdown in them is escaped before it reaches staff. --}}
@php($text = fn ($value) => preg_replace('/([\\\\`*_\[\]|])/', '\\\\$1', \Illuminate\Support\Str::squish((string) $value)))
<x-mail::message :logo="\App\Support\MailLogo::src($message ?? null)">
<x-slot:preheader>{{ $requisition->requester_name }} submitted request {{ $requisition->request_number }}. It's waiting for review.</x-slot:preheader>
# New requisition request

**{{ $requisition->request_number }}** is waiting for review.

**Requested by:** {{ $text($requisition->requester_name) }}<br>
**Designation:** {{ $text($requisition->designation) ?: '—' }}<br>
**Purpose:** {{ $text($requisition->purpose) }}

<x-mail::table>
| Item | Quantity |
| :--- | ---: |
@foreach ($requisition->items as $line)
| {{ $text($line->inventoryItem?->name ?? '—') }} | {{ number_format($line->requested_qty) }} {{ $text($line->inventoryItem?->unit) }} |
@endforeach
</x-mail::table>

<x-mail::button :url="$reviewUrl">
Review request
</x-mail::button>

Thanks,<br>
{{ config('app.name') }}

<x-slot:subcopy>
You get these emails because new request alerts are on for your account. You can turn them off in Settings › Profile.
</x-slot:subcopy>
</x-mail::message>
