<?php

namespace App\Livewire\Inventory;

use App\Enums\AdjustmentType;
use App\Livewire\Concerns\OpensFromAddress;
use App\Livewire\Concerns\SortsTable;
use App\Models\InventoryAdjustments;
use App\Models\InventoryBatches;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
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
    use SortsTable;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $type = '';

    public int $perPage = 15;

    /** '' is newest first. */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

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
        return $this->applySort(InventoryAdjustments::query())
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
            ->paginate($this->perPage);
    }

    /**
     * @param  Builder<InventoryAdjustments>  $query
     * @return Builder<InventoryAdjustments>
     */
    protected function applySort(Builder $query): Builder
    {
        $direction = $this->sortDirection();

        match ($this->sortColumn()) {
            'created_at' => $query->orderBy('created_at', $direction),
            'type' => $this->orderByRank($query, 'type', array_column(AdjustmentType::cases(), 'value'), $direction),
            'item' => $query->orderBy(InventoryBatches::query()
                ->join('inventory_items', 'inventory_items.id', '=', 'inventory_batches.inventory_item_id')
                ->select('inventory_items.name')
                ->whereColumn('inventory_batches.id', 'inventory_adjustments.batch_id'), $direction),
            'requested_by' => $query->orderBy('requested_by', $direction),
            'approved_by' => $query->orderBy('approved_by', $direction),
            default => $query->latest(),
        };

        return $query->orderBy('id', $this->sortColumn() === null ? 'desc' : $direction);
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'created_at' => 'Date',
            'type' => 'Type',
            'item' => 'Item',
            'requested_by' => 'Requested By',
            'approved_by' => 'Approved By',
        ];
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
