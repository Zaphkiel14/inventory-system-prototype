@php($text = \App\Support\MailMarkdown::text(...))
<x-mail::message :logo="\App\Support\MailLogo::src($message ?? null)">
<x-slot:preheader>{{ $expiringCount }} expiring within 90 days, {{ $expiredCount }} already expired.</x-slot:preheader>
# Expiry reminder

@if ($expiringCount > 0)
**{{ number_format($expiringCount) }} {{ str('batch')->plural($expiringCount) }}** with stock left will expire within 90 days. Use these first.

- Within 30 days: **{{ number_format($counts[30]) }}**
- In 31 to 60 days: **{{ number_format($counts[60]) }}**
- In 61 to 90 days: **{{ number_format($counts[90]) }}**
@endif

@if ($expiredCount > 0)
**{{ number_format($expiredCount) }} {{ str('batch')->plural($expiredCount) }}** already expired and still {{ $expiredCount === 1 ? 'has' : 'have' }} stock on record. Write {{ $expiredCount === 1 ? 'it' : 'them' }} off in Expiration Monitoring.
@endif

@if ($batches !== [])
<x-mail::table>
| Expires | Item | Batch | Location | Remaining |
| :--- | :--- | :--- | :--- | ---: |
@foreach ($batches as $batch)
| {{ $batch['expires'] }} ({{ $batch['days_left'] === 0 ? 'today' : $batch['days_left'].' '.str('day')->plural($batch['days_left']) }}) | {{ $text($batch['name']) }} ({{ $text($batch['item_code']) }}) | {{ $text($batch['batch_number']) }} | {{ $text($batch['location']) }} | {{ number_format($batch['remaining_qty']) }}{{ $batch['unit'] ? ' '.$text($batch['unit']) : '' }} |
@endforeach
</x-mail::table>
@endif

@if ($hiddenCount > 0)
{{ number_format($hiddenCount) }} more {{ str('batch')->plural($hiddenCount) }} expiring later {{ $hiddenCount === 1 ? 'is' : 'are' }} listed in Expiration Monitoring.
@endif

<x-mail::button :url="$monitoringUrl">
Open Expiration Monitoring
</x-mail::button>

Thanks,<br>
{{ config('app.full_name') }}

<x-slot:subcopy>
You get this weekly reminder because stock alerts are on for your account. You can turn them off in Settings › Profile.
</x-slot:subcopy>
</x-mail::message>
