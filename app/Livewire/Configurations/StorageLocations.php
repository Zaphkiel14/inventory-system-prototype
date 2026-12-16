<?php

namespace App\Livewire\Configurations;

use App\Models\StorageLocations as StorageLocation;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Storage locations list with search, sort and delete.
 *
 * Deferred: the page paints a skeleton first and loads the location list in a request
 * fired straight after paint.
 */
#[Defer]
#[Title('Storage Locations')]
class StorageLocations extends Component
{
    use WithPagination;

    public string $search = '';

    /** Columns the list can be sorted by; anything else falls back to name. */
    private const SORTABLE = [
        'name',
        'type',
        'inventory_batches_count',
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
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    #[On('storage-location-saved')]
    public function refreshLocations(): void
    {
        unset($this->locations);
    }

    public function delete(int $id): void
    {
        $location = StorageLocation::withCount('inventoryBatches')->findOrFail($id);

        if ($location->inventory_batches_count > 0) {
            Flux::toast(
                text: "{$location->name} still has {$location->inventory_batches_count} batch(es). Move or adjust them first.",
                heading: 'Cannot delete',
                variant: 'danger'
            );

            return;
        }

        $location->delete();

        unset($this->locations);

        Flux::toast(
            text: 'Storage location deleted successfully',
            heading: 'Success',
            variant: 'success'
        );
    }

    /** @return LengthAwarePaginator<int, StorageLocation> */
    #[Computed]
    public function locations(): LengthAwarePaginator
    {
        return StorageLocation::query()
            ->withCount('inventoryBatches')
            ->when($this->search, function ($query) {
                $query->where(function ($query) {
                    $query->where('name', 'like', "%{$this->search}%")
                        ->orWhere('type', 'like', "%{$this->search}%");
                });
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
        return view('livewire.configurations.placeholders.storage-locations');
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
        return view('livewire.configurations.storage-locations');
    }
}
