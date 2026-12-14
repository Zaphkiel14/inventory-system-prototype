<?php

namespace App\Livewire\Concerns;

use Flux\Flux;
use Livewire\Attributes\Url;

/**
 * Honouring ?open=ID, the link from another record to this page's window.
 * The address can hold anything, so it is checked here, used once and cleared.
 */
trait OpensFromAddress
{
    use ReadsAddressIds;

    #[Url(except: '')]
    public mixed $open = '';

    /**
     * Open the window of one record, or return false when there is none.
     */
    abstract protected function openRecord(int $id): bool;

    protected function openFromAddress(): void
    {
        if ($this->open === '' || $this->open === null) {
            return;
        }

        $id = $this->addressId($this->open);
        $this->open = '';

        if ($id === null || ! $this->openRecord($id)) {
            Flux::toast(text: 'That record was not found.', heading: 'Not found', variant: 'danger');
        }
    }
}
