<?php

namespace App\Livewire\Requisitions\Concerns;

use App\Enums\PropertyDocumentType;
use App\Livewire\Forms\IssuancesForm;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Services\Inventory\BatchAllocator;
use App\Services\Property\PropertyDocumentDrafter;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The release panel of an approved or partially issued request, previewing
 * which batches each line would draw from, and closing a remaining balance.
 *
 * @property-read Requisitions|null $releasing
 * @property-read Requisitions|null $closing
 * @property-read Collection<int, int> $onHand
 * @property-read array<int, array{allocations: Collection<int, array{batch: InventoryBatches, quantity: int}>, shortfall: int}> $preview
 */
trait ReleasesRequests
{
    public IssuancesForm $releaseForm;

    /** Request in the close-balance modal; set by confirmClose() only. */
    #[Locked]
    public ?int $closingId = null;

    /**
     * The requisition openRequest() already loaded with everything the release
     * panel shows, so releasing() does not query it again in the same request.
     */
    protected ?Requisitions $loadedReleasing = null;

    /**
     * Ask for the reason before closing a request's remaining balance.
     */
    public function confirmClose(int $id): void
    {
        $requisition = Requisitions::query()->releasable()->find($id);

        if ($requisition === null) {
            Flux::toast(text: 'This request has nothing left to release.', heading: 'Unable to close', variant: 'danger');

            return;
        }

        Flux::modal('request-detail')->close();

        $this->closeRequest();
        $this->closingId = $requisition->id;
        unset($this->closing);

        Flux::modal('close-balance')->show();
    }

    public function closeRemaining(): void
    {
        if ($this->closingId === null) {
            return;
        }

        $requisition = $this->releaseForm->closeRemaining($this->closingId);

        $this->dispatch('requisition-closed', requisitionId: $requisition->id);

        $this->releaseForm->initialize();
        $this->closingId = null;
        unset($this->closing);
        $this->forgetList();

        Flux::modal('close-balance')->close();

        Flux::toast(
            text: "Request {$requisition->request_number} closed. Nothing more will be released.",
            heading: 'Balance closed',
            variant: 'success'
        );
    }

    /**
     * The requisition in the close-balance modal.
     */
    #[Computed]
    public function closing(): ?Requisitions
    {
        return $this->closingId
            ? Requisitions::query()->with('items.inventoryItem')->find($this->closingId)
            : null;
    }

    /**
     * The requisition in the release modal. Queries only while the modal is
     * open (form loaded); dismissRelease() clears it when the modal closes.
     */
    #[Computed]
    public function releasing(): ?Requisitions
    {
        if (! $this->releaseForm->requisition_id) {
            return null;
        }

        if ($this->loadedReleasing?->id === $this->releaseForm->requisition_id) {
            return $this->loadedReleasing;
        }

        return Requisitions::query()->with($this->releasingRelations())->find($this->releaseForm->requisition_id);
    }

    /**
     * @return array<int|string, mixed>
     */
    protected function releasingRelations(): array
    {
        return [
            'latestApproval.decidedBy',
            'items.inventoryItem',
            'stockIssuances' => fn ($q) => $q->latest('released_at')->latest('id'),
            'stockIssuances.stockIssuanceItems.requisitionItem.inventoryItem',
            'stockIssuances.stockIssuanceItems.batches.inventoryBatch',
        ];
    }

    /**
     * Usable stock on hand per item on this requisition.
     *
     * @return Collection<int, int>
     */
    #[Computed]
    public function onHand(): Collection
    {
        if (! $this->releasing) {
            return collect();
        }

        return InventoryItems::query()
            ->whereKey($this->releasing->items->pluck('inventory_item_id'))
            ->withAvailableQty()
            ->pluck('available_qty', 'id')
            ->map(fn ($qty) => (int) $qty);
    }

    /**
     * Which batches each line would be drawn from for the quantities entered.
     *
     * @return array<int, array{allocations: Collection<int, array{batch: InventoryBatches, quantity: int}>, shortfall: int}>
     */
    #[Computed]
    public function preview(): array
    {
        if (! $this->releasing) {
            return [];
        }

        $lines = $this->releasing->items
            ->filter(fn ($line) => (int) ($this->releaseForm->release[$line->id] ?? 0) > 0 && $line->inventoryItem)
            ->sortBy('id');

        if ($lines->isEmpty()) {
            return [];
        }

        // Every line's batch queue in at most two queries, then planned in PHP
        // cumulatively in line order, exactly as IssuancesForm::store() draws.
        $allocator = app(BatchAllocator::class);
        $queues = $allocator->queueFor($lines->pluck('inventoryItem')->unique('id')->values());
        $taken = [];
        $preview = [];

        foreach ($lines as $line) {
            $preview[$line->id] = $allocator->allocateFrom(
                $queues[$line->inventory_item_id],
                (int) $this->releaseForm->release[$line->id],
                $taken,
            );
        }

        return $preview;
    }

    protected function loadRelease(Requisitions $requisition): void
    {
        $requisition->load($this->releasingRelations());

        $this->releaseForm->load($requisition);
        $this->forgetReleasing();
        $this->loadedReleasing = $requisition;
        $this->planUnits();
    }

    /**
     * A changed release quantity re-plans the batches and the property unit rows.
     */
    public function updatedReleaseForm(mixed $value, string $key): void
    {
        if (str_starts_with($key, 'release')) {
            unset($this->preview);
            $this->planUnits();
        }
    }

    /**
     * Rebuild the per-unit rows (brand/model/serial) from the batch preview.
     */
    public function planUnits(): void
    {
        if ($this->releasing) {
            $this->releaseForm->planUnits($this->releasing, $this->preview);
        }
    }

    /**
     * Checks the entered fields, then asks for confirmation before release().
     */
    public function confirmRelease(): void
    {
        $this->releaseForm->validateInput();

        Flux::modal('confirm-release')->show();
    }

    public function release(): void
    {
        Flux::modal('confirm-release')->close();

        try {
            $issuance = $this->releaseForm->store();
        } catch (ValidationException $e) {
            // Stock may have moved since the preview: show the current plan.
            unset($this->preview);
            $this->planUnits();

            throw $e;
        }

        $this->dispatch('stock-issued',
            issuanceId: $issuance->id,
            propertyDrafts: PropertyDocuments::query()->drafts()->where('stock_issuance_id', $issuance->id)->count(),
        );

        $this->closeRequest();
        $this->forgetList();

        Flux::modal('request-detail')->close();

        Flux::toast(
            text: "Issuance {$issuance->issuance_number} recorded.",
            heading: 'Items released',
            variant: 'success'
        );
    }

    /**
     * Open an issuance's ICS/PAR drafts: the ICS list (or the PAR list when
     * there are no ICS drafts) filtered to that issuance, with the counts
     * flashed as "property-documents-drafted".
     *
     * Release already drafts the documents, so this mostly just opens them.
     * It still runs the (idempotent) drafter first, which tops up any units
     * that somehow have no line yet and never duplicates existing ones.
     */
    public function draftPropertyDocuments(int $issuanceId): void
    {
        $drafts = app(PropertyDocumentDrafter::class)->forIssuance(StockIssuances::query()->findOrFail($issuanceId));

        $ics = $drafts->where('type', PropertyDocumentType::Ics)->count();
        $par = $drafts->where('type', PropertyDocumentType::Par)->count();

        session()->flash('property-documents-drafted', $drafts->isEmpty()
            ? 'This issuance has no property units waiting for an ICS or PAR.'
            : sprintf('%d ICS and %d PAR draft%s ready to complete.', $ics, $par, $ics + $par === 1 ? '' : 's'));

        $this->redirectRoute($ics > 0 || $par === 0 ? 'property-management.ics' : 'property-management.par', ['issuance' => $issuanceId]);
    }

    protected function forgetReleasing(): void
    {
        $this->loadedReleasing = null;
        unset($this->releasing, $this->onHand, $this->preview);
    }
}
