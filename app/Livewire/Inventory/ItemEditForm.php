<?php

namespace App\Livewire\Inventory;

use App\Livewire\Forms\InventoryItemsForm;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Support\InventoryCache;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

class ItemEditForm extends Component
{
    public InventoryItemsForm $form;

    #[On('edit-inventory-item')]
    public function edit(int $itemId): void
    {
        $item = InventoryItems::findOrFail($itemId);

        $this->form->resetValidation();
        $this->form->setItem($item);

        Flux::modal('edit-item')->show();
    }

    /** @return Collection<int, InventoryCategories> */
    #[Computed]
    public function categories(): Collection
    {
        return InventoryCache::categories()->where('is_active', true)->values();
    }

    public function save(): void
    {
        $this->form->update();

        Flux::modal('edit-item')->close();

        Flux::toast(
            text: 'Inventory item updated successfully.',
            heading: 'Success',
            variant: 'success'
        );

        $this->dispatch('inventory-item-updated');
    }

    public function render(): View
    {
        return view('livewire.inventory.item-edit-form');
    }
}
