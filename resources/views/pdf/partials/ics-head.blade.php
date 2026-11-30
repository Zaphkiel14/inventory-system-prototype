{{--
Top of the ICS printout (Appendix 59): the shared COA letterhead, the title,
then Fund Cluster and the ICS No.

Expects the controller's $seal, $entity_name, $entity_address,
$fund_cluster and $document_number.
--}}
@include('pdf.partials.coa-letterhead', [
    'appendix' => 'Appendix 59',
    'boxLines' => ['INVENTORY', 'CUSTODIAN SLIP', 'Rev 0', '17 September 2018'],
])

<div class="ics-title">INVENTORY CUSTODIAN SLIP</div>

<table class="meta">
    <tr>
        <td class="label" style="width: 11%;">Fund Cluster:</td>
        <td class="fill meta-strong" style="width: 44%;">{{ $fund_cluster }}</td>
        <td class="label meta-strong" style="width: 15%; padding-left: 16px;">ICS No.:</td>
        <td class="fill meta-strong">{{ $document_number }}</td>
    </tr>
</table>
