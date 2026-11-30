{{--
ICS signature block: two equal columns ("Received from:" / "Received by:").
Only the heading is left aligned; the name, position/office and date sit
centred on underlines with captions beneath.

Expects $columns: [heading => ['name' => ?string, 'position' => ?string, 'date' => ?DateTimeInterface]].
Optional $nameCaptions: [heading => caption] for the caption under the name
(default "Signature Over Printed Name"), e.g. the PAR's end user and custodian.
Optional $twoLineNameCaption (default false): reserves two lines for the name
caption in every column so a wrapped caption doesn't push one column down.
--}}
@php
    $nameCaptions ??= [];
    $twoLineNameCaption ??= false;
    $signatureDate = fn ($value): string => $value instanceof \DateTimeInterface ? $value->format('F j, Y') : '';
@endphp
<div class="keep-together">
    <table class="ics-sign">
        <tr>
            @foreach ($columns as $heading => $person)
                <td class="ics-sign-col{{ $loop->first ? '' : ' ics-sign-divider' }}">
                    <div class="ics-sign-head">{{ $heading }}</div>
                    <div class="ics-sign-space"></div>

                    <div class="ics-sign-line ics-sign-name">{{ $person['name'] ?? '' }}</div>
                    <div class="ics-sign-caption{{ $twoLineNameCaption ? ' ics-sign-caption-2' : '' }}">{{ $nameCaptions[$heading] ?? 'Signature Over Printed Name' }}</div>

                    <div class="ics-sign-line">{{ $person['position'] ?? '' }}</div>
                    <div class="ics-sign-caption">Position/Office</div>

                    <div class="ics-sign-line">{{ $signatureDate($person['date'] ?? null) }}</div>
                    <div class="ics-sign-caption">Date</div>
                </td>
            @endforeach
        </tr>
    </table>
</div>
