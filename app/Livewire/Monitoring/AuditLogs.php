<?php

namespace App\Livewire\Monitoring;

use App\Enums\AuditAction;
use App\Enums\ExportColumnType;
use App\Enums\PropertyDocumentType;
use App\Livewire\Concerns\ClampsPerPage;
use App\Livewire\Concerns\ExportsTables;
use App\Models\AuditLogs as AuditLog;
use App\Models\PropertyDocumentLines;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Date;
use Livewire\Attributes\Computed;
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
 */
class AuditLogs extends Component
{
    use ClampsPerPage;
    use ExportsTables;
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

    public int $perPage = 15;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'action', 'auditableType', 'from', 'to', 'user', 'perPage'], true)) {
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
     * Every entry the filters match, newest first: what the table pages through
     * and the export lists.
     *
     * @return Builder<AuditLog>
     */
    protected function filteredLogs(): Builder
    {
        return AuditLog::query()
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
            ->when(trim($this->search) !== '', function (Builder $query) {
                $term = '%'.trim($this->search).'%';

                $query->where(fn (Builder $query) => $query
                    ->where('reason', 'like', $term)
                    ->orWhere('subject_label', 'like', $term)
                    ->orWhereIn('user_id', User::query()->select('id')->where('name', 'like', $term)));
            })
            ->latest('created_at')
            ->latest('id');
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
        $this->reset('search', 'action', 'auditableType', 'from', 'to', 'user');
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

    /** One "field: old → new" line per changed field. */
    private function changeLines(AuditLog $log): string
    {
        $display = fn (mixed $value): string => match (true) {
            $value === null, $value === '' => '—',
            is_bool($value) => $value ? 'true' : 'false',
            is_array($value) => json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '',
            default => (string) $value,
        };

        $lines = [];

        foreach ($log->changes() as $field => [$old, $new]) {
            $lines[] = $field.': '.$display($old).' → '.$display($new);
        }

        return implode("\n", $lines);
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
            $this->user !== '' ? 'User: '.($this->users[(int) $this->user] ?? '#'.(int) $this->user) : null,
            $this->searchFilterLine($this->search),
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
