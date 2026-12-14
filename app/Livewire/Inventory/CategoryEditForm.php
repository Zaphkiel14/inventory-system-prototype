<?php

namespace App\Livewire\Inventory;

use App\Livewire\Forms\InventoryCategoriesForm;
use App\Models\InventoryCategories;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class CategoryEditForm extends Component
{
    public InventoryCategoriesForm $form;

    #[On('edit-inventory-category')]
    public function edit(int $categoryId): void
    {
        $this->form->load(InventoryCategories::query()->findOrFail($categoryId));

        Flux::modal('edit-category')->show();
    }

    public function update(): void
    {
        $this->form->update();

        Flux::modal('edit-category')->close();

        Flux::toast(
            text: 'Inventory category updated successfully',
            heading: 'Success',
            variant: 'success'
        );

        $this->dispatch('inventory-category-updated');
    }

    public function render(): View
    {
        return view('livewire.inventory.category-edit-form');
    }
}
