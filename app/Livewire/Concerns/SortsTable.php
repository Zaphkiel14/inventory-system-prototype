<?php

namespace App\Livewire\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Column sorting for a list page.
 *
 * The page declares its own public string $sortBy and $sortDirection (their
 * defaults differ per page). A sortBy of '' means the page's default order.
 * Both are client-writable, so queries read them through sortColumn() and
 * sortDirection(), never directly.
 *
 * @property string $sortBy
 * @property string $sortDirection
 */
trait SortsTable
{
    /**
     * The sortable columns as key => label, in column order.
     *
     * @return array<string, string>
     */
    abstract public function sortOptions(): array;

    /**
     * Sorts by a column; the same column again flips the direction and '' goes
     * back to the page's default order. An unknown column is ignored.
     */
    public function sort(string $column): void
    {
        if ($column === '') {
            $this->reset('sortBy', 'sortDirection');
        } elseif (! array_key_exists($column, $this->sortOptions())) {
            return;
        } elseif ($this->sortBy === $column) {
            $this->sortDirection = $this->sortDirection === 'asc' ? 'desc' : 'asc';
        } else {
            $this->sortBy = $column;
            $this->sortDirection = 'asc';
        }

        $this->afterSort();
    }

    /** What a new order resets. */
    protected function afterSort(): void
    {
        $this->resetPage();
    }

    /** The chosen column if it is a known one, else null. */
    protected function sortColumn(): ?string
    {
        return array_key_exists($this->sortBy, $this->sortOptions()) ? $this->sortBy : null;
    }

    /** @return 'asc'|'desc' */
    protected function sortDirection(): string
    {
        return $this->sortDirection === 'desc' ? 'desc' : 'asc';
    }

    /**
     * Orders by where the column's value sits in $values (a workflow order).
     * $column is a name written in the code, never client input.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  literal-string  $column
     * @param  list<string>  $values
     * @param  'asc'|'desc'  $direction
     * @return Builder<TModel>
     */
    protected function orderByRank(Builder $query, string $column, array $values, string $direction): Builder
    {
        // One key per value keeps the SQL a literal; descending reverses it.
        foreach ($values as $value) {
            $query->orderByRaw('case when '.$column.' = ? then 0 else 1 end '.$direction, [$value]);
        }

        return $query;
    }

    /** Drops a column or direction from the page address that isn't known. */
    protected function sanitizeSort(): void
    {
        if ($this->sortBy !== '' && $this->sortColumn() === null) {
            $this->reset('sortBy', 'sortDirection');
        }

        $this->sortDirection = $this->sortDirection();
    }

    /** The "Sort: …" line of an export; $default describes the default order. */
    protected function sortFilterLine(string $default): string
    {
        $column = $this->sortColumn();

        return 'Sort: '.($column === null
            ? $default
            : $this->sortOptions()[$column].($this->sortDirection() === 'asc' ? ' (ascending)' : ' (descending)'));
    }
}
