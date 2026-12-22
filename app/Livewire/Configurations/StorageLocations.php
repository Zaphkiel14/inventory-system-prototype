<?php

namespace App\Livewire\Configurations;

use App\Livewire\Concerns\SortsTable;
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
    use SortsTable;
    use WithPagination;

    public string $search = '';

    public string $sortBy = 'name';

    public string $sortDirection = 'asc';

    public int $perPage = 10;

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
            ->orderBy($this->sortColumn() ?? 'name', $this->sortDirection())
            ->orderBy('id')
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

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'name' => 'Name',
            'type' => 'Type',
            'inventory_batches_count' => 'Batches',
        ];
    }

    public function render(): View
    {
        return view('livewire.configurations.storage-locations');
    }
}
