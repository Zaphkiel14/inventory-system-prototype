<?php

namespace App\Livewire\PropertyManagement;

use App\Enums\ExportColumnType;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Livewire\Concerns\SortsTable;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use App\Support\Like;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Every line of every finalized ICS and PAR, with who is accountable for it
 * and where it is. Read only: drafts never show, and nothing here moves stock.
 *
 * @phpstan-type Summary array{count: int, qty: int, total_cost: string, name: ?string, position: ?string}
 *
 * @property-read LengthAwarePaginator<int, PropertyDocumentLines> $lines
 * @property-read array<array-key, string> $accountableOptions
 * @property-read Collection<int, array{label: string, options: Collection<array-key, string>}> $locationOptions
 * @property-read array<string, string> $typeOptions
 * @property-read array<string, string> $statusOptions
 * @property-read Summary $summary
 * @property-read array<array-key, array{name: string, position: ?string}> $accountables
 */
#[Title('Property Register')]
class PropertyRegister extends Component
{
    use ClampsPerPage;
    use ExportsTables;
    use SortsTable;
    use WithPagination;

    /** Sort key => column. "total" is computed, so it has no column. */
    private const SORTS = [
        'property_number' => 'property_document_lines.property_number',
        'item_name' => 'property_document_lines.item_name',
        'document_date' => 'property_documents.document_date',
        'to_name' => 'property_documents.to_name',
        'location' => 'property_documents.location',
        'total' => null,
        'status' => 'property_documents.status',
    ];

    /** Item, property/serial number, brand, model, document number or person. */
    #[Url]
    public string $search = '';

    /** The accountable person's name, or ''. */
    #[Url]
    public string $accountable = '';

    /** '', 'ics-splv', 'ics-sphv' or 'par'. */
    #[Url]
    public string $type = '';

    /** '' or an administrative area id. */
    #[Url]
    public string $location = '';

    /** '' (every finalized status) or a PropertyDocumentStatus value except draft. */
    #[Url]
    public string $status = 'active';

    public string $sortBy = 'document_date';

    public string $sortDirection = 'desc';

    public int $perPage = 15;

    public function mount(): void
    {
        $this->sanitizeFilters();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'accountable', 'type', 'location', 'status', 'perPage'], true)) {
            $this->sanitizeFilters();
            $this->resetPage();
        }
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'property_number' => 'Property No.',
            'item_name' => 'Item',
            'document_date' => 'Document',
            'to_name' => 'Accountable Person',
            'location' => 'Location',
            'total' => 'Total',
            'status' => 'Status',
        ];
    }

    public function clearAccountable(): void
    {
        $this->accountable = '';
        $this->resetPage();
    }

    /** Opens the line's ICS or PAR in the editor modal. */
    public function openDocument(int $id): void
    {
        $this->dispatch('edit-property-document', id: $id);
    }

    /**
     * @return LengthAwarePaginator<int, PropertyDocumentLines>
     */
    #[Computed]
    public function lines(): LengthAwarePaginator
    {
        return $this->sortedLines()->paginate($this->perPage);
    }

    /**
     * Totals over every line the filters match, not just the page.
     *
     * @return Summary
     */
    #[Computed]
    public function summary(): array
    {
        $totals = $this->filteredLines()
            ->toBase()
            ->selectRaw('count(*) as line_count, sum(property_document_lines.quantity) as qty, sum(property_document_lines.quantity * property_document_lines.unit_cost) as total_cost')
            ->first();

        $person = $this->accountable === '' ? null : ($this->accountables[$this->accountable] ?? ['name' => $this->accountable, 'position' => null]);

        return [
            'count' => (int) ($totals->line_count ?? 0),
            'qty' => (int) ($totals->qty ?? 0),
            'total_cost' => Money::fromCentavos(Money::centavos((string) ($totals->total_cost ?? '0'))),
            'name' => $person['name'] ?? null,
            'position' => $person['position'] ?? null,
        ];
    }

    /**
     * Everyone accountable on a finalized document (name => "Name — Position").
     *
     * @return array<array-key, string>
     */
    #[Computed]
    public function accountableOptions(): array
    {
        return array_map(
            fn (array $person): string => $person['position'] === null ? $person['name'] : "{$person['name']} — {$person['position']}",
            $this->accountables,
        );
    }

    /**
     * The accountable people, keyed by trimmed name. Names that differ only in
     * case are one person; the latest document gives the spelling and position.
     *
     * @return array<array-key, array{name: string, position: ?string}>
     */
    #[Computed]
    public function accountables(): array
    {
        return PropertyDocuments::query()
            ->whereNotNull('finalized_at')
            ->whereNotNull('to_name')
            ->orderByDesc('document_date')
            ->orderByDesc('id')
            ->toBase()
            ->get(['to_name', 'to_position'])
            ->map(fn (object $row): array => [
                'name' => trim((string) $row->to_name),
                'position' => filled($row->to_position) ? trim((string) $row->to_position) : null,
            ])
            ->filter(fn (array $person): bool => $person['name'] !== '')
            ->unique(fn (array $person): string => Str::lower($person['name']))
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)
            ->mapWithKeys(fn (array $person): array => [$person['name'] => $person])
            ->all();
    }

    /**
     * @return Collection<int, array{label: string, options: Collection<array-key, string>}>
     */
    #[Computed]
    public function locationOptions(): Collection
    {
        try {
            return app(AdministrativeAreaService::class)->groupedOptions();
        } catch (Throwable $e) {
            report($e);

            return collect();
        }
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function typeOptions(): array
    {
        return [
            'ics-splv' => 'ICS (SPLV)',
            'ics-sphv' => 'ICS (SPHV)',
            PropertyDocumentType::Par->value => 'PAR',
        ];
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return collect(PropertyDocumentStatus::cases())
            ->reject(fn (PropertyDocumentStatus $status) => $status === PropertyDocumentStatus::Draft)
            ->mapWithKeys(fn (PropertyDocumentStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    public function exportPdf(): ?StreamedResponse
    {
        return $this->exportFiltered('pdf');
    }

    public function exportXlsx(): ?StreamedResponse
    {
        return $this->exportFiltered('xlsx');
    }

    public function render(): View
    {
        return view('livewire.property-management.property-register');
    }

    protected function exportSlug(): string
    {
        return 'property-register';
    }

    protected function exportRowCount(): int
    {
        $this->sanitizeFilters();

        return $this->filteredLines()->count();
    }

    /**
     * @param  'pdf'|'xlsx'  $format
     */
    protected function exportFiltered(string $format): ?StreamedResponse
    {
        return $this->exportTable($format, function (int $count): array {
            $summary = $this->summary;

            return [
                'title' => 'Property Register',
                'filters' => $this->filterLines(),
                'summary' => [
                    'Lines' => number_format($count),
                    'Quantity' => number_format($summary['qty']),
                    'Total cost' => ExportColumnType::Money->display($summary['total_cost']),
                ],
                'sections' => [[
                    'heading' => null,
                    'columns' => [
                        ['header' => 'Property / Inventory No.', 'type' => ExportColumnType::Text],
                        ['header' => 'Item', 'type' => ExportColumnType::Text],
                        ['header' => 'Serial No.', 'type' => ExportColumnType::Text],
                        ['header' => 'Accountable Person', 'type' => ExportColumnType::Text],
                        ['header' => 'Position', 'type' => ExportColumnType::Text],
                        ['header' => 'Location', 'type' => ExportColumnType::Text],
                        ['header' => 'Type', 'type' => ExportColumnType::Text],
                        ['header' => 'Document No.', 'type' => ExportColumnType::Text],
                        ['header' => 'Date', 'type' => ExportColumnType::Date],
                        ['header' => 'Status', 'type' => ExportColumnType::Text],
                        ['header' => 'Qty', 'type' => ExportColumnType::Integer],
                        ['header' => 'Unit Cost', 'type' => ExportColumnType::Money],
                        ['header' => 'Total Cost', 'type' => ExportColumnType::Money],
                    ],
                    'rows' => array_values($this->sortedLines()->lazy(500)->map(fn (PropertyDocumentLines $line): array => [
                        $line->property_number,
                        implode(' ', array_filter([$line->item_name, $line->brand, $line->model])),
                        $line->serial_number,
                        $line->getAttribute('to_name'),
                        $line->getAttribute('to_position'),
                        PropertyDocuments::joinLocation($line->getAttribute('location'), $line->getAttribute('location_detail')),
                        $this->typeLabel($line),
                        $line->getAttribute('document_number'),
                        $line->getAttribute('document_date'),
                        $line->getAttribute('doc_status')->label(),
                        $line->quantity,
                        (float) $line->unit_cost,
                        (float) $line->total_cost,
                    ])->all()),
                ]],
            ];
        });
    }

    /**
     * Lines of finalized documents matching the filters, unordered.
     *
     * @return Builder<PropertyDocumentLines>
     */
    protected function filteredLines(): Builder
    {
        return PropertyDocumentLines::query()
            ->join('property_documents', 'property_documents.id', '=', 'property_document_lines.property_document_id')
            ->whereNotNull('property_documents.finalized_at')
            ->when($this->status !== '', fn (Builder $query) => $query->where('property_documents.status', $this->status))
            ->when($this->type === PropertyDocumentType::Par->value, fn (Builder $query) => $query->where('property_documents.type', PropertyDocumentType::Par))
            ->when(str_starts_with($this->type, 'ics-'), fn (Builder $query) => $query
                ->where('property_documents.type', PropertyDocumentType::Ics)
                ->where('property_documents.ics_class', Str::after($this->type, 'ics-')))
            ->when($this->location !== '', fn (Builder $query) => $query->where('property_documents.location_area_id', (int) $this->location))
            ->when($this->accountable !== '', fn (Builder $query) => $query->whereIn('property_documents.to_name', $this->accountableSpellings()))
            ->when(trim($this->search) !== '', function (Builder $query) {
                $term = Like::contains($this->search);

                $query->where(function (Builder $query) use ($term) {
                    foreach (['item_name', 'property_number', 'serial_number', 'brand', 'model'] as $column) {
                        $query->whereRaw(Like::clause("property_document_lines.{$column}"), [$term], 'or');
                    }

                    $query->whereRaw(Like::clause('property_documents.document_number'), [$term], 'or')
                        ->whereRaw(Like::clause('property_documents.to_name'), [$term], 'or');
                });
            });
    }

    /**
     * Every stored spelling of the accountable person's name, matched the way
     * accountables() groups them. Compared in PHP because SQLite's LOWER()
     * only folds ASCII letters, so it would miss "PEÑA" for "Peña".
     *
     * @return list<string>
     */
    private function accountableSpellings(): array
    {
        $name = Str::lower(trim($this->accountable));

        return array_values(PropertyDocuments::query()
            ->whereNotNull('finalized_at')
            ->whereNotNull('to_name')
            ->distinct()
            ->pluck('to_name')
            ->filter(fn (string $spelling): bool => Str::lower(trim($spelling)) === $name)
            ->all());
    }

    /**
     * The filtered lines with their document's columns, in the table's order.
     *
     * @return Builder<PropertyDocumentLines>
     */
    protected function sortedLines(): Builder
    {
        $sortBy = $this->sortColumn() ?? 'document_date';
        $direction = $this->sortDirection();

        return $this->filteredLines()
            ->select([
                'property_document_lines.*',
                'property_documents.type as doc_type',
                'property_documents.ics_class',
                'property_documents.document_number',
                'property_documents.document_date',
                'property_documents.status as doc_status',
                'property_documents.to_name',
                'property_documents.to_position',
                'property_documents.location',
                'property_documents.location_detail',
            ])
            ->withCasts([
                'doc_type' => PropertyDocumentType::class,
                'ics_class' => PropertyClass::class,
                'doc_status' => PropertyDocumentStatus::class,
                'document_date' => 'date',
            ])
            ->tap(fn (Builder $query) => $sortBy === 'status'
                ? $this->orderByRank($query, 'property_documents.status', array_column(PropertyDocumentStatus::cases(), 'value'), $direction)
                : $query->orderBy(self::SORTS[$sortBy] ?? DB::raw('property_document_lines.quantity * property_document_lines.unit_cost'), $direction))
            ->orderBy('property_document_lines.id', $direction);
    }

    /**
     * Drop filter values the page doesn't offer; the browser can send anything.
     */
    private function sanitizeFilters(): void
    {
        if ($this->status !== '' && ! array_key_exists($this->status, $this->statusOptions)) {
            $this->status = 'active';
        }

        if (! array_key_exists($this->type, $this->typeOptions)) {
            $this->type = '';
        }

        if (! ctype_digit($this->location)) {
            $this->location = '';
        }

        $this->accountable = trim($this->accountable);

        if ($this->accountable === '') {
            return;
        }

        // A row's own spelling may differ in case from the option it belongs to.
        foreach ($this->accountables as $person) {
            if (Str::lower($person['name']) === Str::lower($this->accountable)) {
                $this->accountable = $person['name'];

                return;
            }
        }
    }

    private function typeLabel(PropertyDocumentLines $line): string
    {
        $class = $line->getAttribute('ics_class');

        return $this->typeOptions[$class === null ? PropertyDocumentType::Par->value : 'ics-'.$class->value] ?? '';
    }

    /**
     * Only the filters the query applies.
     *
     * @return list<string>
     */
    private function filterLines(): array
    {
        $area = null;

        foreach ($this->location === '' ? [] : $this->locationOptions as $group) {
            $area ??= $group['options'][(int) $this->location] ?? null;
        }

        return array_values(array_filter([
            $this->accountable === '' ? null : 'Accountable: '.($this->summary['name'] ?? $this->accountable),
            $this->type === '' ? null : 'Type: '.$this->typeOptions[$this->type],
            $this->location === '' ? null : 'Location: '.($area === null ? '#'.$this->location : ltrim($area, '— ')),
            'Status: '.($this->statusOptions[$this->status] ?? 'All'),
            $this->searchFilterLine($this->search),
            $this->sortBy === 'document_date' && $this->sortDirection === 'desc' ? null : $this->sortFilterLine('Newest document first'),
        ]));
    }
}
