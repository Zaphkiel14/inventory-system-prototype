<?php

namespace App\Livewire\Inventory;

use App\Livewire\Concerns\OpensFromAddress;
use App\Models\InventoryItems;
use App\Support\InventoryCache;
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
 * Inventory items list with search, sort and the item details modal.
 *
 * Deferred: the page paints a skeleton first and loads the item list in a request
 * fired straight after paint.
 */
#[Defer]
#[Title('Items')]
class Items extends Component
{
    use OpensFromAddress;
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '' = all, 'active' or 'inactive'. */
    #[Url(except: '')]
    public string $status = '';

    #[Url(except: null)]
    public ?int $category = null;

    /** Columns the list can be sorted by; anything else falls back to name. */
    private const SORTABLE = [
        'item_code',
        'name',
        'unit',
        'requires_expiry',
        'minimum_stock',
        'reorder_level',
        'is_active',
        'available_qty',
    ];

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    public int $perPage = 10;

    public function sort(string $column): void
    {
        if (! in_array($column, self::SORTABLE, true)) {
            return;
        }

        if ($this->sortBy === $column) {
            $this->sortDirection =
                $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    #[On('inventory-item-created')]
    public function refreshItems(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->sanitizeStatus();
        $this->resetPage();
    }

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    /** A status from the page address or the browser is checked here. */
    public function mount(): void
    {
        $this->sanitizeStatus();
        $this->openFromAddress();
    }

    protected function openRecord(int $id): bool
    {
        if (! InventoryItems::query()->whereKey($id)->exists()) {
            return false;
        }

        $this->view($id);

        return true;
    }

    protected function sanitizeStatus(): void
    {
        if (! in_array($this->status, ['', 'active', 'inactive'], true)) {
            $this->status = '';
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status', 'category');
        $this->resetPage();
    }

    /**
     * Whether an empty list means "nothing matches" rather than "no items yet".
     */
    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->search !== '' || $this->status !== '' || $this->category !== null;
    }

    /**
     * Category filter choices (id => name).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function categories(): array
    {
        return InventoryCache::categories()->pluck('name', 'id')->all();
    }

    /** Item shown in the read-only details modal. */
    public ?int $viewingId = null;

    public function view(int $itemId): void
    {
        $this->viewingId = $itemId;
        unset($this->viewing);

        Flux::modal('view-item')->show();
    }

    /** Closes the details modal and hands the item to the edit modal. */
    public function editViewing(): void
    {
        if ($this->viewingId === null) {
            return;
        }

        Flux::modal('view-item')->close();
        $this->dispatch('edit-inventory-item', itemId: $this->viewingId);
    }

    #[Computed]
    public function viewing(): ?InventoryItems
    {
        if ($this->viewingId === null) {
            return null;
        }

        return InventoryItems::query()
            ->with(['inventoryCategory' => fn ($q) => $q->orderBy('name')])
            ->withAvailableQty()
            ->withCommittedQty()
            ->withCount([
                'inventoryBatches',
                'inventoryBatches as usable_batches_count' => fn ($q) => $q->usable(),
            ])
            ->find($this->viewingId);
    }

    /** @return LengthAwarePaginator<int, InventoryItems> */
    #[Computed]
    public function items(): LengthAwarePaginator
    {
        return InventoryItems::query()
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('item_code', 'like', "%{$this->search}%")
                        ->orWhere('name', 'like', "%{$this->search}%");
                });
            })
            ->when($this->status !== '', fn ($query) => $query->where('is_active', $this->status === 'active'))
            ->when($this->category !== null, fn ($query) => $query->whereHas(
                'inventoryCategory',
                fn ($query) => $query->whereKey($this->category),
            ))
            ->withAvailableQty()
            ->orderBy($this->sortColumn(), $this->sortDirection === 'desc' ? 'desc' : 'asc')
            ->paginate($this->perPage);
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.inventory.placeholders.items');
    }

    /**
     * The sort column, limited to SORTABLE (sortBy is client-writable).
     */
    protected function sortColumn(): string
    {
        return in_array($this->sortBy, self::SORTABLE, true) ? $this->sortBy : 'name';
    }

    public function render(): View
    {
        return view('livewire.inventory.items');
    }
}
