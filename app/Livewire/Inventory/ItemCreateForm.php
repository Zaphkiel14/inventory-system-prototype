<?php

namespace App\Livewire\Inventory;

use App\Livewire\Forms\InventoryItemsForm;
use App\Models\InventoryCategories;
use App\Support\InventoryCache;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Component;

class ItemCreateForm extends Component
{
    public InventoryItemsForm $form;

    public function mount(): void
    {
        $this->form = new InventoryItemsForm($this, 'form');
    }

    /** @return Collection<int, InventoryCategories> */
    #[Computed]
    public function categories(): Collection
    {
        return InventoryCache::categories()->where('is_active', true)->values();
    }

    public function save(): void
    {
        $this->form->store();

        Flux::modal('create-item')->close();

        Flux::toast(
            text: 'Inventory item created successfully.',
            heading: 'Success',
            variant: 'success'
        );

        $this->dispatch('inventory-item-created');
    }

    public function render(): View
    {
        return view('livewire.inventory.item-create-form');
    }
}
