<?php

namespace App\Livewire\Inventory;

use App\Enums\AdjustmentType;
use App\Livewire\Concerns\OpensFromAddress;
use App\Models\InventoryAdjustments;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The adjustment log (append-only), with the create form embedded as a modal.
 *
 * Deferred: the page paints a skeleton first and loads the log (and the
 * embedded form) in a request fired straight after paint.
 *
 * @property-read LengthAwarePaginator<int, InventoryAdjustments> $adjustments
 */
#[Defer]
#[Title('Adjustments')]
class Adjustments extends Component
{
    use OpensFromAddress;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    public int $perPage = 15;

    /** Adjustment shown in the read-only details window. */
    public ?int $viewingId = null;

    #[On('adjustment-recorded')]
    public function refreshAdjustments(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedType(): void
    {
        $this->sanitizeType();
        $this->resetPage();
    }

    /** A type from the page address or the browser is checked here. */
    public function mount(): void
    {
        $this->sanitizeType();
        $this->openFromAddress();
    }

    public function view(int $adjustmentId): void
    {
        $this->viewingId = $adjustmentId;
        unset($this->viewing);

        Flux::modal('view-adjustment')->show();
    }

    public function closeView(): void
    {
        $this->viewingId = null;
        unset($this->viewing);
    }

    #[Computed]
    public function viewing(): ?InventoryAdjustments
    {
        return $this->viewingId
            ? InventoryAdjustments::query()
                ->with(['inventoryBatch.inventoryItem', 'inventoryBatch.storageLocation', 'recordedBy'])
                ->find($this->viewingId)
            : null;
    }

    protected function openRecord(int $id): bool
    {
        if (! InventoryAdjustments::query()->whereKey($id)->exists()) {
            return false;
        }

        $this->view($id);

        return true;
    }

    protected function sanitizeType(): void
    {
        if (AdjustmentType::tryFrom($this->type) === null) {
            $this->type = '';
        }
    }

    /**
     * @return LengthAwarePaginator<int, InventoryAdjustments>
     */
    #[Computed]
    public function adjustments(): LengthAwarePaginator
    {
        return InventoryAdjustments::query()
            ->with(['inventoryBatch.inventoryItem', 'inventoryBatch.storageLocation', 'recordedBy'])
            ->when($this->type !== '', fn ($query) => $query->where('type', $this->type))
            ->when($this->search, function ($query) {
                $term = "%{$this->search}%";

                $query->where(function ($query) use ($term) {
                    $query->where('reason', 'like', $term)
                        ->orWhere('requested_by', 'like', $term)
                        ->orWhere('approved_by', 'like', $term)
                        ->orWhereHas('inventoryBatch', fn ($q) => $q
                            ->where('batch_number', 'like', $term)
                            ->orWhere('lot_number', 'like', $term)
                            ->orWhereHas('inventoryItem', fn ($q) => $q
                                ->where('name', 'like', $term)
                                ->orWhere('item_code', 'like', $term)));
                });
            })
            ->latest()
            ->latest('id')
            ->paginate($this->perPage);
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.inventory.placeholders.adjustments');
    }

    public function render(): View
    {
        return view('livewire.inventory.adjustments');
    }
}
