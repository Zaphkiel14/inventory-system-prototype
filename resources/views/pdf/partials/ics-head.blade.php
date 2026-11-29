{{--
Top of the ICS printout (Appendix 59): seal, left-aligned entity letterhead,
the form box, a thick-over-thin double rule under the heading and box (not
under the seal), the title, then Fund Cluster and the ICS No.

Expects the controller's $seal, $entity_name, $entity_address,
$fund_cluster and $document_number.
--}}
@php
    $hasSeal = filled($seal ?? null);
@endphp
<div class="ics-appendix">Appendix 59</div>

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
            <div class="ics-section">PROPERTY AND SUPPLY SECTION</div>
        </td>
        <td class="ics-box-cell">
            <div class="ics-box">
                INVENTORY<br>
                CUSTODIAN SLIP<br>
                Rev 0<br>
                17 September 2018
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

<div class="ics-title">INVENTORY CUSTODIAN SLIP</div>

<table class="meta">
    <tr>
        <td class="label" style="width: 11%;">Fund Cluster:</td>
        <td class="fill" style="width: 44%;">{{ $fund_cluster }}</td>
        <td class="label" style="width: 15%; padding-left: 16px;">ICS No.:</td>
        <td class="fill" style="font-weight: bold;">{{ $document_number }}</td>
    </tr>
</table>
