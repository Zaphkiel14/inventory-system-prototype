<?php

namespace App\Services\Inventory;

use App\Models\InventoryAdjustments;
use App\Models\InventoryTransactions;
use App\Models\StockIssuances;
use App\Models\StockReceipts;
use Illuminate\Support\Collection;

/**
 * Resolves the document (receipt, issuance, adjustment) behind ledger entries.
 */
class TransactionReferences
{
    /**
     * Look up the document behind each entry, one query per document type
     * (the supplier and the request number come in by join, not a second query).
     * Keys are "{reference_type}:{reference_id}".
     *
     * @param  Collection<int, InventoryTransactions>  $transactions
     * @return array<string, array{label: string, detail: ?string, url: string}>
     */
    public function resolve(Collection $transactions): array
    {
        $ids = $transactions->groupBy('reference_type')->map(fn (Collection $g) => $g->pluck('reference_id')->unique()->values());
        $out = [];

        if ($receipts = $ids->get(StockReceipts::class)) {
            StockReceipts::query()
                ->leftJoin('suppliers', 'suppliers.id', '=', 'stock_receipts.supplier_id')
                ->whereIn('stock_receipts.id', $receipts)
                ->toBase()
                ->get(['stock_receipts.id', 'stock_receipts.reference_number', 'stock_receipts.is_donation', 'stock_receipts.purchase_order_number', 'suppliers.name as supplier_name'])
                ->each(function (object $r) use (&$out) {
                    $out[StockReceipts::class.':'.$r->id] = [
                        'label' => $r->reference_number,
                        'url' => route('inventory.receiving', ['open' => $r->id]),
                        'detail' => collect([$r->is_donation ? 'Donation' : null, $r->supplier_name, $r->purchase_order_number ? 'PO '.$r->purchase_order_number : null])->filter()->join(' · '),
                    ];
                });
        }

        if ($issuances = $ids->get(StockIssuances::class)) {
            StockIssuances::query()
                ->leftJoin('requisitions', 'requisitions.id', '=', 'stock_issuances.requisition_id')
                ->whereIn('stock_issuances.id', $issuances)
                ->toBase()
                ->get(['stock_issuances.id', 'stock_issuances.issuance_number', 'stock_issuances.received_by', 'stock_issuances.requisition_id', 'requisitions.request_number'])
                ->each(function (object $i) use (&$out) {
                    $out[StockIssuances::class.':'.$i->id] = [
                        'label' => $i->issuance_number,
                        'url' => route('requisitions.index', ['open' => $i->requisition_id]),
                        'detail' => collect([$i->request_number, $i->received_by ? 'to '.$i->received_by : null])->filter()->join(' · '),
                    ];
                });
        }

        if ($adjustments = $ids->get(InventoryAdjustments::class)) {
            InventoryAdjustments::whereKey($adjustments)->get()
                ->each(function (InventoryAdjustments $a) use (&$out) {
                    $out[InventoryAdjustments::class.':'.$a->id] = [
                        'label' => $a->type->label(),
                        'url' => route('inventory.adjustments', ['open' => $a->id]),
                        'detail' => $a->reason,
                    ];
                });
        }

        return $out;
    }
}
