<?php

namespace App\Livewire\Requisitions\Concerns;

use App\Enums\RequisitionStatus;
use App\Livewire\Concerns\SortsTable;
use App\Livewire\Forms\IssuancesForm;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;

/**
 * The requisition list: search, status filter with live counts, sort, and the
 * one request open in the detail window. What the window shows follows the
 * request's status: review (pending), release (approved or partially issued)
 * or a read-only summary.
 *
 * @property-read LengthAwarePaginator<int, Requisitions> $requests
 * @property-read array<string, int> $statusCounts
 * @property-read string|null $panel
 * @property-read Requisitions|null $opened
 * @property-read Requisitions|null $viewing
 * @property-read Collection<int, PropertyDocuments> $propertyDocuments
 */
trait ManagesRequestList
{
    use SortsTable;

    #[Url(as: 'q', except: '')]
    public string $search = '';

    /** 'action' (needs action), 'release' (to release), 'all' or a RequisitionStatus value. */
    #[Url(except: 'action')]
    public string $status = 'action';

    /** A request id to open on load; comes from the address, so read in mount(). */
    #[Url(except: '')]
    public mixed $open = '';

    /** The request in the detail window. */
    #[Locked]
    public ?int $openId = null;

    public int $perPage = 10;

    /** '' keeps the status's own order (applyListSort). */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

    #[On('request-submitted')]
    public function refreshRequests(): void
    {
        unset($this->statusCounts);
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatus(): void
    {
        $this->sanitizeStatus();
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'status');
        $this->resetPage();
    }

    protected function sanitizeStatus(): void
    {
        if (! array_key_exists($this->status, $this->statusFilters())) {
            $this->status = 'action';
        }
    }

    /**
     * The status chips, in display order. "To release" is reached only by links
     * (the dashboard and the old Issuances address), so its chip is listed only
     * while it is the active filter.
     *
     * @return array<string, string> filter value => label
     */
    public function statusFilters(): array
    {
        $filters = ['action' => 'Needs action'];

        if ($this->status === 'release') {
            $filters['release'] = 'To release';
        }

        foreach ([
            RequisitionStatus::Pending,
            RequisitionStatus::Approved,
            RequisitionStatus::PartiallyIssued,
            RequisitionStatus::Issued,
            RequisitionStatus::Rejected,
            RequisitionStatus::Cancelled,
        ] as $status) {
            $filters[$status->value] = $status->label();
        }

        return [...$filters, 'all' => 'All'];
    }

    /**
     * The statuses the current filter shows; null for all of them.
     *
     * @return list<string>|null
     */
    protected function filteredStatuses(string $filter): ?array
    {
        return match ($filter) {
            'all' => null,
            'action' => array_map(
                fn (RequisitionStatus $status) => $status->value,
                [RequisitionStatus::Pending, ...IssuancesForm::RELEASABLE],
            ),
            'release' => array_map(fn (RequisitionStatus $status) => $status->value, IssuancesForm::RELEASABLE),
            default => [$filter],
        };
    }

    /**
     * Every chip's count, from one grouped query. The search does not narrow
     * them.
     *
     * @return array<string, int>
     */
    #[Computed]
    public function statusCounts(): array
    {
        $totals = Requisitions::query()
            ->toBase()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [];

        foreach (array_keys($this->statusFilters()) as $filter) {
            $statuses = $this->filteredStatuses($filter);

            $counts[$filter] = (int) ($statuses === null ? $totals->sum() : $totals->only($statuses)->sum());
        }

        return $counts;
    }

    /**
     * @return LengthAwarePaginator<int, Requisitions>
     */
    #[Computed]
    public function requests(): LengthAwarePaginator
    {
        return $this->listQuery()
            ->with('latestApproval.decidedBy')
            ->withCount('items')
            ->withSum('items', 'requested_qty')
            ->withSum('items', 'approved_qty')
            ->withSum('items', 'released_qty')
            ->withSum('items', 'outstanding_qty')
            ->paginate($this->perPage);
    }

    /**
     * @return Builder<Requisitions>
     */
    protected function listQuery(): Builder
    {
        $statuses = $this->filteredStatuses($this->status);

        return $this->applyListSort(Requisitions::query()
            ->when($statuses !== null, fn (Builder $query) => $query->whereIn('status', $statuses))
            ->when($this->search, function (Builder $query) {
                $term = "%{$this->search}%";

                $query->where(function (Builder $query) use ($term) {
                    $query->where('request_number', 'like', $term)
                        ->orWhere('purpose', 'like', $term)
                        ->orWhere('requester_name', 'like', $term)
                        ->orWhere('designation', 'like', $term)
                        ->orWhere('tracking_code', 'like', $term)
                        ->orWhereHas('requester', fn (Builder $q) => $q->where('name', 'like', $term))
                        ->orWhereHas('stockIssuances', fn (Builder $q) => $q
                            ->where('issuance_number', 'like', $term)
                            ->orWhere('received_by', 'like', $term))
                        ->orWhereHas('items.inventoryItem', fn (Builder $q) => $q
                            ->where('name', 'like', $term)
                            ->orWhere('item_code', 'like', $term));
                });
            }));
    }

    /**
     * @param  Builder<Requisitions>  $query
     * @return Builder<Requisitions>
     */
    protected function applyListSort(Builder $query): Builder
    {
        $column = $this->sortColumn();

        if ($column !== null) {
            $direction = $this->sortDirection();

            if ($column === 'status') {
                $this->orderByRank($query, 'status', array_map(fn (RequisitionStatus $status) => $status->value, [
                    RequisitionStatus::Pending,
                    RequisitionStatus::Approved,
                    RequisitionStatus::PartiallyIssued,
                    RequisitionStatus::Issued,
                    RequisitionStatus::Rejected,
                    RequisitionStatus::Cancelled,
                ]), $direction);
            } else {
                $query->orderBy($column, $direction);
            }

            return $query->orderBy('id', $direction);
        }

        // Work queues are worked oldest-first; history reads newest-first.
        $queues = ['action', 'release', RequisitionStatus::Pending->value, RequisitionStatus::Approved->value, RequisitionStatus::PartiallyIssued->value];

        if (in_array($this->status, $queues, true)) {
            return $query->orderBy('submitted_at')->orderBy('id');
        }

        return $query->latest('submitted_at')->latest('id');
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'request_number' => 'Request No.',
            'requester_name' => 'Requester',
            'status' => 'Status',
            'submitted_at' => 'Submitted',
        ];
    }

    /**
     * Which panel the detail window shows. It follows what was loaded when the
     * request was opened; every action re-checks the status under lock.
     */
    #[Computed]
    public function panel(): ?string
    {
        return match (true) {
            $this->approvalForm->requisition_id !== null => 'review',
            $this->releaseForm->requisition_id !== null => 'release',
            $this->openId !== null => 'summary',
            default => null,
        };
    }

    /**
     * The request in the detail window, whichever panel it is on.
     */
    #[Computed]
    public function opened(): ?Requisitions
    {
        return match ($this->panel) {
            'review' => $this->reviewing,
            'release' => $this->releasing,
            'summary' => $this->viewing,
            default => null,
        };
    }

    /**
     * The request in the read-only summary. Queries only while it is open.
     */
    #[Computed]
    public function viewing(): ?Requisitions
    {
        return $this->panel === 'summary'
            ? Requisitions::query()
                ->with($this->releasingRelations())
                ->with('closedBy')
                ->find($this->openId)
            : null;
    }

    /**
     * The ICS and PAR documents drawn from the open request's issuances.
     *
     * @return Collection<int, PropertyDocuments>
     */
    #[Computed]
    public function propertyDocuments(): Collection
    {
        // Documents are only ever drafted from an issuance, so without one
        // (a pending request has none) there is nothing to query.
        $issued = in_array($this->panel, ['release', 'summary'], true)
            && $this->opened?->stockIssuances->isNotEmpty();

        return $issued
            ? PropertyDocuments::query()->where('requisition_id', $this->openId)->orderBy('id')->get()
            : new Collection;
    }

    public function openRequest(int $id): void
    {
        $requisition = Requisitions::query()->find($id);

        $this->resetWindow();

        if ($requisition === null) {
            Flux::modal('request-detail')->close();
            Flux::toast(text: 'That request was not found.', heading: 'Not found', variant: 'danger');

            return;
        }

        $this->openId = $requisition->id;

        if ($requisition->status === RequisitionStatus::Pending) {
            $this->loadReview($requisition);
        } elseif (in_array($requisition->status, IssuancesForm::RELEASABLE, true)) {
            $this->loadRelease($requisition);
        }

        unset($this->panel, $this->opened, $this->viewing, $this->propertyDocuments);

        Flux::modal('request-detail')->show();
    }

    /**
     * The detail window was closed: stop loading that request on later
     * requests.
     */
    public function closeRequest(): void
    {
        $this->resetWindow();
        $this->open = '';
    }

    protected function resetWindow(): void
    {
        $this->openId = null;
        $this->approvalForm->initialize();
        $this->releaseForm->initialize();
        $this->forgetReviewing();
        $this->forgetReleasing();
        unset($this->panel, $this->opened, $this->viewing, $this->propertyDocuments);
    }

    /** Honours ?open=ID, which the address can set to anything. */
    protected function openFromAddress(): void
    {
        if (is_int($this->open) || (is_string($this->open) && ctype_digit($this->open))) {
            $this->openRequest((int) $this->open);
        }
    }

    /** Lists and counts read before an action are stale after it. */
    protected function forgetList(): void
    {
        unset($this->requests, $this->statusCounts);
    }
}
