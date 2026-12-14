<?php

namespace App\Livewire\Concerns;

/**
 * Ids that arrive in the page address: only positive whole numbers count.
 */
trait ReadsAddressIds
{
    protected function addressId(mixed $value): ?int
    {
        $id = is_int($value) || (is_string($value) && ctype_digit($value)) ? (int) $value : 0;

        return $id > 0 ? $id : null;
    }
}
