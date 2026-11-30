<?php

namespace App\Livewire\Forms;

use App\Models\InventoryCategories;
use Livewire\Attributes\Validate;
use Livewire\Form;

class InventoryCategoriesForm extends Form
{
    public ?InventoryCategories $inventoryCategory;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|string|max:255')]
    public ?string $description = null;

    #[Validate('required|boolean')]
    public bool $is_active = true;

    public function store(): void
    {
        $this->validate();

        InventoryCategories::create([
            'name' => $this->name,
            'description' => $this->normalizedDescription(),
            'is_active' => $this->is_active,
        ]);

        $this->reset();
    }

    public function update(): void
    {
        $this->validate();

        $this->inventoryCategory->update([
            'name' => $this->name,
            'description' => $this->normalizedDescription(),
            'is_active' => $this->is_active,
        ]);
    }

    /**
     * The description as stored: trimmed, and null when left blank (a
     * cleared textarea posts '' rather than null).
     */
    private function normalizedDescription(): ?string
    {
        $description = trim((string) $this->description);

        return $description === '' ? null : $description;
    }
}
