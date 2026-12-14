<?php

namespace App\Livewire\Forms;

use App\Models\InventoryCategories;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Validate;
use Livewire\Form;

class InventoryCategoriesForm extends Form
{
    /** The category being edited, set by load() only. */
    #[Locked]
    public ?int $categoryId = null;

    #[Validate('required|string|max:255')]
    public string $name = '';

    #[Validate('nullable|string|max:255')]
    public ?string $description = null;

    #[Validate('required|boolean')]
    public bool $is_active = true;

    public function initialize(): void
    {
        $this->reset();
        $this->resetValidation();
    }

    public function load(InventoryCategories $category): void
    {
        $this->initialize();
        $this->categoryId = $category->id;
        $this->name = $category->name;
        $this->description = $category->description;
        $this->is_active = (bool) $category->is_active;
    }

    public function store(): void
    {
        $this->validate();

        InventoryCategories::create($this->attributes());

        $this->reset();
    }

    public function update(): void
    {
        $this->validate();

        InventoryCategories::query()->findOrFail($this->categoryId)->update($this->attributes());
    }

    /**
     * @return array{name: string, description: ?string, is_active: bool}
     */
    protected function attributes(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->normalizedDescription(),
            'is_active' => $this->is_active,
        ];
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
