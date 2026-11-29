{{--
ICS signature block: two equal columns ("Received from:" / "Received by:").
Only the heading is left aligned; the name, position/office and date sit
centred on underlines with captions beneath.

Expects $columns: [heading => ['name' => ?string, 'position' => ?string, 'date' => ?DateTimeInterface]].
--}}
@php
    $signatureDate = fn ($value): string => $value instanceof \DateTimeInterface ? $value->format('F d, Y') : '';
@endphp
<div class="keep-together">
    <table class="ics-sign">
        <tr>
            @foreach ($columns as $heading => $person)
                <td class="ics-sign-col{{ $loop->first ? '' : ' ics-sign-divider' }}">
                    <div class="ics-sign-head">{{ $heading }}</div>
                    <div class="ics-sign-space"></div>

                    <div class="ics-sign-line ics-sign-name">{{ $person['name'] ?? '' }}</div>
                    <div class="ics-sign-caption">Signature Over Printed Name</div>

                    <div class="ics-sign-line">{{ $person['position'] ?? '' }}</div>
                    <div class="ics-sign-caption">Position/Office</div>

                    <div class="ics-sign-line">{{ $signatureDate($person['date'] ?? null) }}</div>
                    <div class="ics-sign-caption">Date</div>
                </td>
            @endforeach
        </tr>
    </table>
</div>
