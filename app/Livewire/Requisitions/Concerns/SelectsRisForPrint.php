<?php

namespace App\Livewire\Requisitions\Concerns;

use App\Models\Requisitions;
use App\Services\Property\RisBatch;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Selecting requisitions on a list page and printing their RIS as one PDF.
 * The selection is kept across pages, filters, searches and printing; printing
 * changes nothing.
 *
 * @property-read LengthAwarePaginator<int, Requisitions> $requests
 */
trait SelectsRisForPrint
{
    /** @var array<array-key, mixed> selected requisition ids; set by the browser, so read through selectedIds() */
    public array $selected = [];

    /**
     * The list's requisitions with its filters, search and sort applied, and
     * no eager loads or aggregates.
     *
     * @return Builder<Requisitions>
     */
    abstract protected function listQuery(): Builder;

    /**
     * @param  Builder<Requisitions>  $query
     * @return Builder<Requisitions>
     */
    abstract protected function applyListSort(Builder $query): Builder;

    public function selectPage(): void
    {
        $cut = $this->select(array_values(array_map(
            fn (Requisitions $requisition) => $requisition->id,
            $this->requests->items(),
        )));

        $this->warnWhenCut($cut);
    }

    public function selectAllMatching(): void
    {
        $cut = $this->select($this->listQuery()
            ->whereKeyNot($this->selectedIds())
            ->limit(RisBatch::MAX_SELECTION + 1)
            ->pluck('id')
            ->all());

        $this->warnWhenCut($cut);
    }

    public function clearSelection(): void
    {
        $this->selected = [];
        $this->resetErrorBag('selected');
    }

    /**
     * Open one PDF of the selected requisitions, in the list's sort order.
     * Filters don't apply: everything selected prints.
     */
    public function printSelected(): void
    {
        $selected = $this->selectedIds();

        $ids = $selected === [] ? [] : $this->applyListSort(Requisitions::query()->whereKey($selected))
            ->pluck('id')
            ->all();

        if ($ids === []) {
            throw ValidationException::withMessages(['selected' => 'Select at least one requisition to print.']);
        }

        if (count($ids) > RisBatch::MAX_SELECTION) {
            throw ValidationException::withMessages(['selected' => RisBatch::tooManyMessage()]);
        }

        $lines = RisBatch::lineCount($ids);

        if ($lines > RisBatch::MAX_LINES) {
            throw ValidationException::withMessages(['selected' => RisBatch::tooManyLinesMessage($lines)]);
        }

        $this->resetErrorBag('selected');

        $this->dispatch('open-pdf', url: route('requisitions.ris-batch', ['ids' => implode(',', $ids)]));
    }

    /**
     * Add ids to the selection, existing ticks first, and cap the whole of it
     * at RisBatch::MAX_SELECTION.
     *
     * @param  array<int, int>  $ids
     * @return bool whether anything was left out
     */
    protected function select(array $ids): bool
    {
        $combined = array_values(array_unique([...$this->selectedIds(), ...$ids]));
        $this->selected = array_slice($combined, 0, RisBatch::MAX_SELECTION);

        return count($combined) > RisBatch::MAX_SELECTION;
    }

    protected function warnWhenCut(bool $cut): void
    {
        if ($cut) {
            Flux::toast(
                text: 'Selection is limited to '.RisBatch::MAX_SELECTION.' requisitions. Print these, then clear the selection and narrow the filters to select the rest.',
                heading: 'Selection limit',
                variant: 'warning'
            );
        }
    }

    /**
     * The selection as unique positive ids. Only ints and digit strings count;
     * anything else a tampered request sends is dropped.
     *
     * @return list<int>
     */
    protected function selectedIds(): array
    {
        return array_values(array_unique(array_filter(
            array_map(fn (mixed $id): int => is_int($id) || (is_string($id) && ctype_digit($id)) ? (int) $id : 0, $this->selected),
            fn (int $id) => $id > 0,
        )));
    }
}
