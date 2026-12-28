<?php

namespace App\Livewire\PropertyManagement;

use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Livewire\Concerns\OpensFromAddress;
use App\Livewire\Concerns\SortsTable;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Support\Like;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Shared list for ICS and PAR documents: search, status, renewal-due and
 * source-issuance filters, sorting and pagination. Line counts and totals
 * come from aggregate subqueries, so the page is one list query plus the
 * paginator count and the eager-loaded requisitions.
 *
 * Numbered documents can be selected (kept across pages, filters and sorting)
 * and printed as one PDF; printing changes nothing.
 *
 * Each row carries lines_count and lines_total (2dp string).
 *
 * @property-read LengthAwarePaginator<int, PropertyDocuments> $documents
 * @property-read array<string, string> $statusOptions
 */
abstract class PropertyDocumentList extends Component
{
    use OpensFromAddress;
    use SortsTable;
    use WithPagination;

    /** Columns the list can be sorted by. */
    public const SORTABLE = ['document_date', 'document_number', 'to_name', 'renewal_due_on', 'status', 'classification'];

    /** Days ahead the "renewal due" filter looks. */
    public const RENEWAL_WINDOW_DAYS = 30;

    /** Most documents in one batch print. */
    public const MAX_SELECTION = 50;

    /** Most lines, over all documents, in one batch print: the render cost grows with them. */
    public const MAX_BATCH_LINES = 200;

    public string $search = '';

    /** '' for every status, or a PropertyDocumentStatus value. */
    public string $status = '';

    /** Active documents whose renewal falls within RENEWAL_WINDOW_DAYS (or is overdue). */
    public bool $renewalDue = false;

    /** Only documents drafted from this stock issuance (set by the post-release redirect). */
    #[Url]
    public ?int $issuance = null;

    public string $sortBy = 'document_date';

    public string $sortDirection = 'desc';

    public int $perPage = 10;

    /** @var array<array-key, mixed> selected document ids; set by the browser, so read through selectedIds() */
    public array $selected = [];

    abstract public function documentType(): PropertyDocumentType;

    /**
     * @return view-string
     */
    abstract protected function viewName(): string;

    public function mount(): void
    {
        $this->openFromAddress();
    }

    protected function openRecord(int $id): bool
    {
        if (! PropertyDocuments::query()->where('type', $this->documentType())->whereKey($id)->exists()) {
            return false;
        }

        $this->dispatch('edit-property-document', id: $id);

        return true;
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'status', 'renewalDue', 'issuance', 'perPage'], true)) {
            if ($property === 'status' && $this->status !== '' && PropertyDocumentStatus::tryFrom($this->status) === null) {
                $this->status = '';
            }

            $this->resetPage();
        }
    }

    /**
     * Only an ICS has a class.
     *
     * @return array<string, string>
     */
    public function sortOptions(): array
    {
        return [
            'document_number' => 'Document No.',
            ...($this->documentType() === PropertyDocumentType::Ics ? ['classification' => 'Class'] : []),
            'document_date' => 'Date',
            'to_name' => 'Received by',
            'renewal_due_on' => 'Renewal due',
            'status' => 'Status',
        ];
    }

    public function clearIssuance(): void
    {
        $this->issuance = null;
        $this->resetPage();
    }

    #[On('property-document-saved')]
    public function refreshDocuments(): void
    {
        unset($this->documents);
    }

    /*
     * Selection and batch printing
     */

    public function selectPage(): void
    {
        $cut = $this->select(collect($this->documents->items())
            ->filter(fn (PropertyDocuments $document) => filled($document->document_number))
            ->map(fn (PropertyDocuments $document) => $document->id)
            ->all());

        $this->warnWhenCut($cut);
    }

    public function selectAllMatching(): void
    {
        $cut = $this->select($this->query()
            ->whereNotNull('document_number')
            ->whereKeyNot($this->selectedIds())
            ->limit(self::MAX_SELECTION + 1)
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
     * Open one PDF of the selected numbered documents, in the list's sort
     * order. The selection is kept.
     */
    public function printSelected(): void
    {
        $selected = $this->selectedIds();

        $ids = $selected === [] ? [] : $this->applySort(PropertyDocuments::query()
            ->where('type', $this->documentType())
            ->whereNotNull('document_number')
            ->whereKey($selected))
            ->pluck('id')
            ->all();

        if ($ids === []) {
            throw ValidationException::withMessages(['selected' => 'Select at least one numbered document to print.']);
        }

        if (count($ids) > self::MAX_SELECTION) {
            throw ValidationException::withMessages(['selected' => 'Print at most '.self::MAX_SELECTION.' documents at a time.']);
        }

        $lines = PropertyDocumentLines::query()->whereIn('property_document_id', $ids)->count();

        if ($lines > self::MAX_BATCH_LINES) {
            throw ValidationException::withMessages(['selected' => self::tooManyLinesMessage($lines)]);
        }

        $this->resetErrorBag('selected');

        $this->dispatch('open-pdf', url: route('property-management.documents.batch-pdf', [
            'type' => $this->documentType()->value,
            'ids' => implode(',', $ids),
        ]));
    }

    public static function tooManyLinesMessage(int $lines): string
    {
        return "These documents have {$lines} lines; print at most ".self::MAX_BATCH_LINES.' lines at a time. Deselect some and try again.';
    }

    /**
     * @return LengthAwarePaginator<int, PropertyDocuments>
     */
    #[Computed]
    public function documents(): LengthAwarePaginator
    {
        $page = $this->query()
            ->with('requisition:id,ris_number,request_number,office')
            ->withCount('lines')
            ->withSum('lines as lines_total_raw', DB::raw('quantity * unit_cost'))
            ->paginate($this->perPage);

        $page->getCollection()->each(function (PropertyDocuments $document): void {
            $document->setAttribute('lines_total', number_format((float) ($document->getAttribute('lines_total_raw') ?? 0), 2, '.', ''));
        });

        return $page;
    }

    /**
     * Status filter choices (value => label).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return collect(PropertyDocumentStatus::cases())
            ->mapWithKeys(fn (PropertyDocumentStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    /**
     * The list's documents with its filters, search and sort applied.
     *
     * @return Builder<PropertyDocuments>
     */
    protected function query(): Builder
    {
        return $this->applySort(PropertyDocuments::query()
            ->where('type', $this->documentType())
            ->when($this->status !== '', fn (Builder $query) => $query->where('status', $this->status))
            ->when($this->renewalDue, fn (Builder $query) => $query
                ->where('status', PropertyDocumentStatus::Active)
                // "< the day after" includes the last day of the window and can use an index.
                ->where('renewal_due_on', '<', today()->addDays(self::RENEWAL_WINDOW_DAYS + 1)->toDateString()))
            ->when($this->issuance, fn (Builder $query, int $issuance) => $query->where('stock_issuance_id', $issuance))
            ->when(trim($this->search) !== '', function (Builder $query) {
                $term = Like::contains($this->search);

                $query->where(fn (Builder $query) => $query
                    ->whereRaw(Like::clause('document_number'), [$term])
                    ->whereRaw(Like::clause('to_name'), [$term], 'or')
                    ->whereRaw(Like::clause('fund_cluster'), [$term], 'or')
                    ->orWhereHas('lines', fn (Builder $q) => $q
                        ->whereRaw(Like::clause('property_number'), [$term])
                        ->whereRaw(Like::clause('serial_number'), [$term], 'or')
                        ->whereRaw(Like::clause('item_name'), [$term], 'or'))
                    ->orWhereHas('requisition', fn (Builder $q) => $q
                        ->whereRaw(Like::clause('office'), [$term])
                        ->whereRaw(Like::clause('ris_number'), [$term], 'or')));
            }));
    }

    /**
     * @param  Builder<PropertyDocuments>  $query
     * @return Builder<PropertyDocuments>
     */
    protected function applySort(Builder $query): Builder
    {
        $sortBy = $this->sortColumn() ?? 'document_date';
        $direction = $this->sortDirection();

        match ($sortBy) {
            'classification' => $this->orderByRank($query, 'ics_class', [PropertyClass::Splv->value, PropertyClass::Sphv->value], $direction),
            'status' => $this->orderByRank($query, 'status', array_column(PropertyDocumentStatus::cases(), 'value'), $direction),
            default => $query->orderBy($sortBy, $direction),
        };

        return $query->orderBy('id', $direction);
    }

    /**
     * Add ids to the selection, existing ticks first, and cap the whole of it
     * at MAX_SELECTION.
     *
     * @param  array<int, int>  $ids
     * @return bool whether anything was left out
     */
    protected function select(array $ids): bool
    {
        $combined = array_values(array_unique([...$this->selectedIds(), ...$ids]));
        $this->selected = array_slice($combined, 0, self::MAX_SELECTION);

        return count($combined) > self::MAX_SELECTION;
    }

    protected function warnWhenCut(bool $cut): void
    {
        if ($cut) {
            Flux::toast(
                text: 'Selection is limited to '.self::MAX_SELECTION.' documents. Print these, then clear the selection and narrow the filters to select the rest.',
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

    public function render(): View
    {
        return view($this->viewName());
    }
}
