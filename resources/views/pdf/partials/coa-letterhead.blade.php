{{--
Letterhead shared by the ICS and PAR printouts: italic appendix label, seal,
left-aligned entity heading, the form box, and a thick-over-thin double rule
under the heading and box (not under the seal). Styled by pdf.partials.ics-styles.

Expects: $appendix, $boxLines (lines printed in the form box), plus the
controller's $seal, $entity_name and $entity_address.
Optional:
  $showSection  true (default) prints PROPERTY AND SUPPLY SECTION; false keeps
                its line empty so the heading, seal, box and rule stay where
                they sit on the ICS
--}}
@php
    $hasSeal = filled($seal ?? null);
    $showSection ??= true;
@endphp
<div class="ics-appendix">{{ $appendix }}</div>

<table class="ics-letterhead">
    <tr>
        @if ($hasSeal)
            <td class="ics-seal-cell">
                <img src="{{ $seal }}" alt="" class="ics-seal">
            </td>
        @endif
        <td class="ics-heading{{ $hasSeal ? '' : ' ics-heading-wide' }}">
            <div class="ics-entity">{{ \Illuminate\Support\Str::upper($entity_name) }}</div>
            @if (filled($entity_address ?? null))
                <div class="ics-address">{{ $entity_address }}</div>
            @endif
            @if ($showSection)
                <div class="ics-section">PROPERTY AND SUPPLY SECTION</div>
            @else
                <div class="ics-section">&nbsp;</div>
            @endif
        </td>
        <td class="ics-box-cell">
            <div class="ics-box">
                @foreach ($boxLines as $boxLine)
                    {{ $boxLine }}@unless ($loop->last)<br>@endunless
                @endforeach
            </div>
        </td>
    </tr>
    <tr>
        @if ($hasSeal)
            <td></td>
        @endif
        <td colspan="2" class="ics-rule-cell">
            <div class="ics-rule-thick"></div>
            <div class="ics-rule-thin"></div>
        </td>
    </tr>
</table>
