<?php

namespace App\Livewire\Concerns;

/**
 * Keeps a public $perPage between 1 and 100: the browser can send any value,
 * and 0 divides by zero while a huge one loads the whole table.
 */
trait ClampsPerPage
{
    public function updatedPerPage(): void
    {
        $this->perPage = min(max($this->perPage, 1), 100);
    }
}
