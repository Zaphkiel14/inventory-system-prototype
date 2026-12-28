{{-- The requester types these values on the public form, so they are shown as plain text, never as Markdown. --}}
<x-mail::message :logo="\App\Support\MailLogo::src($message ?? null)">
<x-slot:preheader>We received request {{ $requisition->request_number }}. Tracking code: {{ $requisition->tracking_code }}.</x-slot:preheader>
# Hello {{ \App\Support\MailMarkdown::text($requisition->requester_name) }},

We received your request:
**{{ $requisition->request_number }}**.

Your tracking code is:
**{{ $requisition->tracking_code }}**

We will email you whenever the status of this request changes.

<x-mail::button :url="$trackUrl">
Track your request
</x-mail::button>

Thanks,<br>
{{ config('app.full_name') }}
</x-mail::message>
