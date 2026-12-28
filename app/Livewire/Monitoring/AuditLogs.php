<?php

namespace App\Livewire\Monitoring;

use App\Enums\AuditAction;
use App\Enums\ExportColumnType;
use App\Enums\PropertyDocumentType;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Livewire\Concerns\SortsTable;
use App\Models\AuditLogs as AuditLog;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The audit trail: who changed what, when and why, with old/new values.
 * Lines are listed under their document's type (an ICS line counts as ICS).
 *
 * @property-read LengthAwarePaginator<int, AuditLog> $logs
 * @property-read array<int, string> $users
 * @property-read array<string, string> $typeOptions
 * @property-read array<string, string> $actionOptions
 * @property-read string|null $subjectLabel
 */
#[Title('Audit Logs')]
class AuditLogs extends Component
{
    use ClampsPerPage;
    use ExportsTables;
    use SortsTable;
    use WithPagination;

    /** Matches user name, record label (document/property/RIS numbers) and reason. */
    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** '' or an AuditAction value. */
    #[Url(except: '')]
    public string $action = '';

    /** '', 'ics', 'par' or 'requisition'. */
    #[Url(as: 'type', except: '')]
    public string $auditableType = '';

    /** Y-m-d */
    #[Url(except: '')]
    public string $from = '';

    /** Y-m-d */
    #[Url(except: '')]
    public string $to = '';

    /** '' or a user id. */
    #[Url(except: '')]
    public string $user = '';

    /** One record's history: "requisition:12", "ics:5" or "par:7". */
    #[Url(except: '')]
    public mixed $subject = '';

    public int $perPage = 15;

    /** '' is newest first. */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

    public function mount(): void
    {
        if ($this->parsedSubject() === null) {
            $this->subject = '';
        }
    }

    public function clearSubject(): void
    {
        $this->subject = '';
        unset($this->subjectLabel, $this->logs);
        $this->resetPage();
    }

    /** What the subject filter shows, such as "RIS 2026-12-0001"; null without one. */
    #[Computed]
    public function subjectLabel(): ?string
    {
        if (! $parsed = $this->parsedSubject()) {
            return null;
        }

        [$type, $id] = $parsed;

        if ($type === AuditLog::SUBJECT_REQUISITION) {
            $requisition = Requisitions::query()->find($id);

            return 'RIS '.($requisition?->ris_number ?: $requisition?->request_number ?: "#{$id}");
        }

        return PropertyDocuments::query()->find($id)?->label() ?? strtoupper($type)." #{$id}";
    }

    /**
     * @return array{0: string, 1: int}|null
     */
    protected function parsedSubject(): ?array
    {
        if (! is_string($this->subject) || preg_match('/^(requisition|ics|par):([1-9]\d{0,17})$/', $this->subject, $parts) !== 1) {
            return null;
        }

        return [$parts[1], (int) $parts[2]];
    }

    /**
     * A requisition's own entries, or a document's and its lines'. Deleted
     * lines are found through the document id their entries recorded.
     *
     * @param  Builder<AuditLog>  $query
     * @param  array{0: string, 1: int}  $subject
     */
    protected function whereSubject(Builder $query, array $subject): void
    {
        [$type, $id] = $subject;

        $query->where('subject_type', $type);

        if ($type === AuditLog::SUBJECT_REQUISITION) {
            $query->where('auditable_type', (new Requisitions)->getMorphClass())->where('auditable_id', $id);

            return;
        }

        $document = (new PropertyDocuments)->getMorphClass();
        $line = (new PropertyDocumentLines)->getMorphClass();

        $query->where(fn (Builder $query) => $query
            ->where(fn (Builder $query) => $query->where('auditable_type', $document)->where('auditable_id', $id))
            ->orWhere(fn (Builder $query) => $query
                ->where('auditable_type', $line)
                ->whereIn('auditable_id', AuditLog::query()
                    ->select('auditable_id')
                    ->where('auditable_type', $line)
                    ->where(fn (Builder $query) => $query
                        ->where('new_values->property_document_id', $id)
                        ->orWhere('old_values->property_document_id', $id)))));
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'action', 'auditableType', 'from', 'to', 'user', 'subject', 'perPage'], true)) {
            $this->resetPage();
        }
    }

    /**
     * @return LengthAwarePaginator<int, AuditLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return $this->filteredLogs()->paginate($this->perPage);
    }

    /**
     * Every entry the filters match, in the chosen order: what the table pages through
     * and the export lists.
     *
     * @return Builder<AuditLog>
     */
    protected function filteredLogs(): Builder
    {
        return $this->applySort(AuditLog::query())
            ->with([
                'user:id,name',
                'auditable' => fn (MorphTo $morph) => $morph->morphWith([
                    PropertyDocumentLines::class => ['document'],
                ]),
            ])
            ->when(AuditAction::tryFrom($this->action), fn (Builder $query, AuditAction $action) => $query->where('action', $action))
            ->when($this->user !== '', fn (Builder $query) => $query->where('user_id', (int) $this->user))
            // Plain bounds rather than whereDate, so the created_at index is used.
            ->when($this->validDate($this->from), fn (Builder $query) => $query->where('created_at', '>=', $this->from.' 00:00:00'))
            // 9999-12-31 needs no upper bound, and the day after it has five digits that SQLite compares as text.
            ->when($this->validDate($this->to) && $this->to < '9999-12-31', fn (Builder $query) => $query->where('created_at', '<', Date::parse($this->to)->addDay()->toDateTimeString()))
            // subject_type/subject_label are captured when the row is written, so
            // rows of deleted drafts and lines still match.
            ->when(in_array($this->auditableType, array_keys($this->typeOptions), true),
                fn (Builder $query) => $query->where('subject_type', $this->auditableType))
            ->when($this->parsedSubject(), fn (Builder $query, array $subject) => $this->whereSubject($query, $subject))
            ->when(trim($this->search) !== '', function (Builder $query) {
                $term = '%'.trim($this->search).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('reason', 'like', $term)
                    ->orWhere('subject_label', 'like', $term)
                    ->orWhereIn('user_id', User::query()->select('id')->where('name', 'like', $term)));
            });
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'created_at' => 'When',
            'user' => 'User',
            'action' => 'Action',
        ];
    }

    /**
     * Entries that tie on a column read newest first.
     *
     * @param  Builder<AuditLog>  $query
     * @return Builder<AuditLog>
     */
    protected function applySort(Builder $query): Builder
    {
        $direction = $this->sortDirection();

        match ($this->sortColumn()) {
            'user' => $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'audit_logs.user_id'), $direction),
            'action' => $this->orderByRank($query, 'action', array_column(AuditAction::cases(), 'value'), $direction),
            default => null,
        };

        $time = $this->sortColumn() === 'created_at' ? $direction : 'desc';

        return $query->orderBy('created_at', $time)->orderBy('id', $time);
    }

    /**
     * Users who appear in the log (id => name).
     *
     * @return array<int, string>
     */
    #[Computed]
    public function users(): array
    {
        return User::query()
            ->whereIn('id', AuditLog::query()->select('user_id')->whereNotNull('user_id'))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * Record type filter choices (key => label).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function typeOptions(): array
    {
        return [
            PropertyDocumentType::Ics->value => 'ICS',
            PropertyDocumentType::Par->value => 'PAR',
            AuditLog::SUBJECT_REQUISITION => 'RIS',
        ];
    }

    /**
     * Action filter choices (value => label).
     *
     * @return array<string, string>
     */
    #[Computed]
    public function actionOptions(): array
    {
        return collect(AuditAction::cases())
            ->mapWithKeys(fn (AuditAction $action) => [$action->value => $action->label()])
            ->all();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'action', 'auditableType', 'from', 'to', 'user', 'subject', 'sortBy', 'sortDirection');
        $this->resetPage();
    }

    public function exportPdf(): ?StreamedResponse
    {
        return $this->exportFiltered('pdf');
    }

    public function exportXlsx(): ?StreamedResponse
    {
        return $this->exportFiltered('xlsx');
    }

    protected function exportSlug(): string
    {
        return 'audit-logs';
    }

    protected function exportRowCount(): int
    {
        // No sanitizing needed: filteredLogs() ignores filter values it doesn't know.
        return $this->filteredLogs()->reorder()->count();
    }

    /**
     * @param  'pdf'|'xlsx'  $format
     */
    protected function exportFiltered(string $format): ?StreamedResponse
    {
        return $this->exportTable($format, fn (int $count): array => [
            'title' => 'Audit Logs',
            'filters' => $this->filterLines(),
            'summary' => ['Entries' => number_format($count)],
            'sections' => [[
                'heading' => null,
                'columns' => [
                    ['header' => 'When', 'type' => ExportColumnType::DateTime],
                    ['header' => 'User', 'type' => ExportColumnType::Text],
                    ['header' => 'Action', 'type' => ExportColumnType::Text],
                    ['header' => 'Record', 'type' => ExportColumnType::Text],
                    ['header' => 'Reason', 'type' => ExportColumnType::Text],
                    ['header' => 'Changes', 'type' => ExportColumnType::Text],
                ],
                'rows' => array_values($this->filteredLogs()->lazy(500)->map(fn (AuditLog $log): array => [
                    $log->created_at,
                    $log->user->name ?? 'System',
                    $log->action->label(),
                    $log->recordLabel(),
                    $log->reason,
                    $this->changeLines($log),
                ])->all()),
            ]],
        ]);
    }

    /** One "Field: old → new" line per changed field. */
    private function changeLines(AuditLog $log): string
    {
        return implode("\n", array_map(
            fn (array $change): string => $change['label'].': '.$change['old'].' → '.$change['new'],
            $log->displayChanges(),
        ));
    }

    /**
     * Only the filters the query applies.
     *
     * @return list<string>
     */
    private function filterLines(): array
    {
        $action = AuditAction::tryFrom($this->action);

        return array_values(array_filter([
            $this->validDate($this->from) ? 'From: '.$this->from : null,
            $this->validDate($this->to) ? 'To: '.$this->to : null,
            $action ? 'Action: '.$action->label() : null,
            isset($this->typeOptions[$this->auditableType]) ? 'Record type: '.$this->typeOptions[$this->auditableType] : null,
            $this->subjectLabel !== null ? 'Record: '.$this->subjectLabel : null,
            $this->user !== '' ? 'User: '.($this->users[(int) $this->user] ?? '#'.(int) $this->user) : null,
            $this->searchFilterLine($this->search),
            $this->sortColumn() === null ? null : $this->sortFilterLine('Newest first'),
        ]));
    }

    private function validDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    public function render(): View
    {
        return view('livewire.monitoring.audit-logs');
    }
}
