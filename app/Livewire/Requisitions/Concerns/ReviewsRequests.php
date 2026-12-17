<?php

namespace App\Livewire\Requisitions\Concerns;

use App\Livewire\Forms\ApprovalsForm;
use App\Models\Requisitions;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Throwable;

/**
 * The review panel of a pending request. Approving only commits quantities
 * (outstanding_qty); stock moves at issuance.
 *
 * @property-read Requisitions|null $reviewing
 * @property-read Collection<int, array{on_hand: int, committed: int, free: int}> $stock
 * @property-read bool $approverMatchesRequester
 * @property-read bool $risPatternMismatch
 * @property-read array{lines: int, units: int, reduced: int} $approvalSummary
 * @property-read Collection<int, array{label: string, options: Collection<array-key, string>}> $areaGroups
 */
trait ReviewsRequests
{
    public ApprovalsForm $approvalForm;

    /**
     * The requisition openRequest() already loaded with everything the review
     * panel shows, so reviewing() does not query it again in the same request.
     */
    protected ?Requisitions $loadedReviewing = null;

    /**
     * Stock read while loading in this request, reused by stock().
     *
     * @var Collection<int, array{on_hand: int, committed: int, free: int}>|null
     */
    protected ?Collection $loadedStock = null;

    /**
     * The requisition under review. Queries only while the panel is open (form
     * loaded).
     */
    #[Computed]
    public function reviewing(): ?Requisitions
    {
        if (! $this->approvalForm->requisition_id) {
            return null;
        }

        if ($this->loadedReviewing?->id === $this->approvalForm->requisition_id) {
            return $this->loadedReviewing;
        }

        return Requisitions::query()->with($this->reviewingRelations())->find($this->approvalForm->requisition_id);
    }

    /**
     * @return list<string>
     */
    protected function reviewingRelations(): array
    {
        return ['items.inventoryItem', 'latestApproval.decidedBy'];
    }

    /**
     * @return Collection<int, array{on_hand: int, committed: int, free: int}>
     */
    #[Computed]
    public function stock(): Collection
    {
        if (! $this->reviewing) {
            return collect();
        }

        if ($this->loadedStock !== null && $this->loadedReviewing?->id === $this->reviewing->id) {
            return $this->loadedStock;
        }

        return ApprovalsForm::stockFor($this->reviewing->items->pluck('inventory_item_id'));
    }

    protected function loadReview(Requisitions $requisition): void
    {
        $requisition->load($this->reviewingRelations());
        $stock = ApprovalsForm::stockFor($requisition->items->pluck('inventory_item_id'));

        // One stock read serves both the form's pre-fill and the panel.
        $this->approvalForm->load($requisition, $stock);
        $this->loadedReviewing = $requisition;
        $this->loadedStock = $stock;
        unset($this->reviewing, $this->stock);
    }

    /**
     * Picking another office re-suggests its RC Code when none is typed.
     */
    public function updatedApprovalFormOfficeAreaId(): void
    {
        if (blank($this->approvalForm->rc_code)) {
            $this->approvalForm->suggestRcCode();
        }
    }

    /**
     * Warning only (never blocks saving): the approver typed the requester's
     * own name, compared case-insensitively after trimming.
     */
    #[Computed]
    public function approverMatchesRequester(): bool
    {
        $approver = mb_strtolower(trim($this->approvalForm->approved_by_name));

        return $approver !== ''
            && $approver === mb_strtolower(trim((string) $this->reviewing?->requester_name));
    }

    /**
     * True when the typed RIS No. doesn't match the RIS pattern setting, so
     * the view can show the override reason field.
     */
    #[Computed]
    public function risPatternMismatch(): bool
    {
        return $this->approvalForm->risPatternMismatch();
    }

    /**
     * Division/Office choices: every administrative area at any level, grouped
     * by top-level area. Empty when the API is unreachable.
     *
     * @return Collection<int, array{label: string, options: Collection<array-key, string>}>
     */
    #[Computed]
    public function areaGroups(): Collection
    {
        try {
            return app(AdministrativeAreaService::class)->groupedOptions();
        } catch (Throwable $e) {
            report($e);

            return collect();
        }
    }

    /**
     * Quick-fill every line with the most that can be approved.
     */
    public function fillMaximum(): void
    {
        if ($this->reviewing) {
            foreach ($this->reviewing->items as $line) {
                $this->approvalForm->approved[$line->id] = min(
                    $line->requested_qty,
                    $this->stock[$line->inventory_item_id]['free'] ?? 0,
                );
            }
        }
    }

    /**
     * What the confirmation dialog summarises: lines approved above 0, total
     * units, and lines approved below what was requested.
     *
     * @return array{lines: int, units: int, reduced: int}
     */
    #[Computed]
    public function approvalSummary(): array
    {
        $summary = ['lines' => 0, 'units' => 0, 'reduced' => 0];

        $lines = $this->reviewing ? $this->reviewing->items : collect();

        foreach ($lines as $line) {
            $qty = max(0, (int) ($this->approvalForm->approved[$line->id] ?? 0));

            if ($qty > 0) {
                $summary['lines']++;
                $summary['units'] += $qty;
            }

            if ($qty < $line->requested_qty) {
                $summary['reduced']++;
            }
        }

        return $summary;
    }

    /**
     * Checks the entered fields, then asks for confirmation before approve().
     */
    public function confirmApprove(): void
    {
        $this->approvalForm->validateInput();

        unset($this->approvalSummary);

        Flux::modal('confirm-approve')->show();
    }

    public function approve(): void
    {
        try {
            $requisition = $this->approvalForm->approve();
        } catch (ValidationException $e) {
            // Show the errors on the review panel, not behind the dialog.
            Flux::modal('confirm-approve')->close();

            throw $e;
        }

        $this->dispatch('request-reviewed');
        $this->closeReview();

        Flux::modal('confirm-approve')->close();

        Flux::toast(
            text: "Request {$requisition->request_number} approved and queued for issuance.",
            heading: 'Approved',
            variant: 'success'
        );
    }

    /** Opens the reject confirmation only once a reason has been given. */
    public function confirmReject(): void
    {
        $this->approvalForm->validateRejection();

        Flux::modal('confirm-reject')->show();
    }

    public function reject(): void
    {
        try {
            $requisition = $this->approvalForm->reject();
        } catch (ValidationException $e) {
            // Show the errors on the review panel, not behind the dialog.
            Flux::modal('confirm-reject')->close();

            throw $e;
        }

        $this->dispatch('request-reviewed');
        $this->closeReview();

        Flux::modal('confirm-reject')->close();

        Flux::toast(
            text: "Request {$requisition->request_number} rejected.",
            heading: 'Rejected',
            variant: 'success'
        );
    }

    protected function closeReview(): void
    {
        $this->closeRequest();
        $this->forgetList();

        Flux::modal('request-detail')->close();
    }

    protected function forgetReviewing(): void
    {
        $this->loadedReviewing = null;
        $this->loadedStock = null;
        unset($this->reviewing, $this->stock);
    }
}
