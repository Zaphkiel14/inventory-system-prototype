<?php

namespace App\Livewire\Inventory;

use App\Models\InventoryCategories;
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
 * Inventory categories list with search and sort.
 *
 * Deferred: the page paints a skeleton first and loads the category list in a request
 * fired straight after paint.
 */
#[Defer]
#[Title('Categories')]
class Categories extends Component
{
    use WithPagination;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** Columns the list can be sorted by; anything else falls back to name. */
    private const SORTABLE = [
        'name',
        'description',
        'is_active',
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

    #[On('inventory-category-created')]
    public function refreshItems(): void
    {
        $this->resetPage();
    }

    #[On('inventory-category-updated')]
    public function refreshCategories(): void
    {
        unset($this->categories);
    }

    /**
     * Inactive categories are no longer offered on items; items already in
     * them keep the link, so this is always allowed.
     */
    public function toggleActive(int $id): void
    {
        $category = InventoryCategories::query()->findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);

        unset($this->categories);

        Flux::toast(
            text: $category->is_active
                ? "{$category->name} is active again and can be picked for items."
                : "{$category->name} is deactivated and won't be offered for items.",
            heading: 'Success',
            variant: 'success'
        );
    }

    public function clearFilters(): void
    {
        $this->reset('search');
        $this->resetPage();
    }

    /**
     * Whether an empty list means "nothing matches" rather than "none yet".
     */
    #[Computed]
    public function hasActiveFilters(): bool
    {
        return $this->search !== '';
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /** @return LengthAwarePaginator<int, InventoryCategories> */
    #[Computed]
    public function categories(): LengthAwarePaginator
    {
        return InventoryCategories::query()
            ->when($this->search, function ($query) {
                $query->where('name', 'like', "%{$this->search}%")
                    ->orWhere('description', 'like', "%{$this->search}%");
            })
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
        return view('livewire.inventory.placeholders.categories');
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
        return view('livewire.inventory.categories');
    }
}
