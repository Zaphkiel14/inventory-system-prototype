<?php

namespace App\Livewire\PropertyManagement;

use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentType;
use App\Enums\RegistrationRequestStatus;
use App\Http\Controllers\Api\V1\IctItemController;
use App\Livewire\Concerns\SortsTable;
use App\Livewire\Forms\PropertyDocumentForm;
use App\Models\InventoryItems;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyRegistrationRequests;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use App\Services\Integration\PmssClient;
use App\Support\AuditContext;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Throwable;

/**
 * Review of property registration requests sent by PMSS. Accepting one drafts
 * an ICS or PAR with a single line prefilled from the request and opens it in
 * the property document editor; rejecting one needs a reason. Both are audited.
 * Nothing here moves stock.
 *
 * @property-read LengthAwarePaginator<int, PropertyRegistrationRequests> $requests
 * @property-read array<int, string> $itemOptions ICT item id => "CODE · Name"
 * @property-read array<string, string> $statusOptions
 */
#[Title('Registration Requests')]
class RegistrationRequests extends Component
{
    use SortsTable;
    use WithPagination;

    private const MAX_FETCHES_PER_MINUTE = 5;

    /** List re-checks after PMSS was asked to send (every 3 seconds in the view). */
    private const ARRIVAL_CHECKS = 10;

    /** '' (all) or a RegistrationRequestStatus value. */
    #[Url]
    public string $status = 'pending';

    /** '' is newest first. */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

    /** The Accept modal's item picker (an ICT item id, or ''); reset after a successful accept. */
    public string $inventoryItemId = '';

    /** Re-checks left; the view polls while above 0. */
    #[Locked]
    public int $arrivalChecksLeft = 0;

    /** Form object, used only to build the draft (never bound in the view). */
    public PropertyDocumentForm $form;

    /** Runs on every request, so actions and polls are refused once access is lost. */
    public function boot(): void
    {
        Gate::authorize('view-registration-requests');
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    /**
     * Ask PMSS to send its waiting requests now instead of on its schedule.
     * It only queues them, so the list is re-checked for a while afterwards.
     * The list itself reloads on every outcome.
     */
    public function fetchNewRequests(PmssClient $pmss): void
    {
        if (! $pmss->isConfigured()) {
            Flux::toast(text: 'The list was reloaded, but PMSS isn\'t connected, so it couldn\'t be asked for new requests.', heading: 'PMSS not connected', variant: 'warning');

            return;
        }

        $key = 'fetch-registration-requests:'.auth()->id();

        if (RateLimiter::tooManyAttempts($key, self::MAX_FETCHES_PER_MINUTE)) {
            Flux::toast(text: 'Try again in '.RateLimiter::availableIn($key).' seconds.', heading: 'Too many tries', variant: 'warning');

            return;
        }

        RateLimiter::hit($key, 60);

        try {
            $queued = $pmss->requestPendingRegistrations();
        } catch (Throwable $e) {
            // PMSS's limit is shared by everyone here, so reaching it isn't a fault.
            if ($e instanceof RequestException && $e->response->status() === 429) {
                Flux::toast(text: 'PMSS was asked several times just now. Try again in a minute.', heading: 'Too many tries', variant: 'warning');

                return;
            }

            report($e);
            Flux::toast(text: 'PMSS couldn\'t be asked for new requests. It still sends them on its own schedule.', heading: 'Refresh failed', variant: 'danger');

            return;
        }

        if ($queued === 0) {
            Flux::toast(text: 'PMSS has no new requests to send.', heading: 'Up to date', variant: 'success');

            return;
        }

        $this->arrivalChecksLeft = self::ARRIVAL_CHECKS;

        Flux::toast(
            text: "PMSS was asked to send {$queued} ".($queued === 1 ? 'request' : 'requests').'. This list updates as they arrive.',
            heading: 'Asked PMSS',
            variant: 'success',
        );
    }

    /** Polled by the view; rendering reloads the list. */
    public function checkForArrivals(): void
    {
        $this->arrivalChecksLeft = max(0, $this->arrivalChecksLeft - 1);
    }

    /**
     * @return LengthAwarePaginator<int, PropertyRegistrationRequests>
     */
    #[Computed]
    public function requests(): LengthAwarePaginator
    {
        return $this->applySort(PropertyRegistrationRequests::query())
            ->with(['line.document', 'inventoryItem', 'reviewer'])
            ->when(RegistrationRequestStatus::tryFrom($this->status), fn ($query, $status) => $query->where('status', $status))
            ->paginate(15);
    }

    /**
     * @param  Builder<PropertyRegistrationRequests>  $query
     * @return Builder<PropertyRegistrationRequests>
     */
    protected function applySort(Builder $query): Builder
    {
        $direction = $this->sortDirection();

        match ($this->sortColumn()) {
            'created_at' => $query->orderBy('created_at', $direction),
            'description' => $query->orderBy('description', $direction),
            'property_number' => $query->orderByRaw('property_number_claimed is null')->orderBy('property_number_claimed', $direction),
            'custodian' => $query->orderBy('custodian_name', $direction),
            'status' => $this->orderByRank($query, 'status', array_column(RegistrationRequestStatus::cases(), 'value'), $direction),
            default => $query->latest('created_at'),
        };

        return $query->orderBy('id', $this->sortColumn() === null ? 'desc' : $direction);
    }

    /** @return array<string, string> */
    public function sortOptions(): array
    {
        return [
            'created_at' => 'Received',
            'description' => 'Description',
            'property_number' => 'Property No.',
            'custodian' => 'Custodian',
            'status' => 'Status',
        ];
    }

    /**
     * ICT items a request can be matched to, for a searchable select.
     *
     * @return array<int, string>
     */
    #[Computed]
    public function itemOptions(): array
    {
        return InventoryItems::query()
            ->whereIn('id', IctItemController::ictItemIds())
            ->orderBy('name')
            ->get(['id', 'item_code', 'name'])
            ->mapWithKeys(fn (InventoryItems $item) => [$item->id => "{$item->item_code} · {$item->name}"])
            ->all();
    }

    /**
     * @return array<string, string>
     */
    #[Computed]
    public function statusOptions(): array
    {
        return collect(RegistrationRequestStatus::cases())
            ->mapWithKeys(fn (RegistrationRequestStatus $status) => [$status->value => $status->label()])
            ->all();
    }

    /**
     * Draft an ICS/PAR from a pending request and open it in the editor.
     *
     * @param  string  $type  'ics' or 'par'
     * @param  string|null  $icsClass  'splv' or 'sphv' for an ICS
     */
    public function accept(int $id, string $type, ?string $icsClass, int $inventoryItemId): void
    {
        $values = Validator::make(
            ['type' => $type, 'icsClass' => $icsClass, 'inventoryItemId' => $inventoryItemId],
            [
                'type' => ['required', Rule::enum(PropertyDocumentType::class)],
                'icsClass' => [
                    Rule::requiredIf($type === PropertyDocumentType::Ics->value),
                    'nullable',
                    Rule::in([PropertyClass::Splv->value, PropertyClass::Sphv->value]),
                ],
                'inventoryItemId' => ['required', 'integer', Rule::in(IctItemController::ictItemIds()->pluck('inventory_item_id'))],
            ],
            ['inventoryItemId.in' => 'Pick an ICT item.', 'inventoryItemId.required' => 'Pick an ICT item.'],
        )->validate();

        $documentType = PropertyDocumentType::from($values['type']);
        $class = $documentType === PropertyDocumentType::Ics ? PropertyClass::from($values['icsClass']) : null;

        [$documentId, $taken] = DB::transaction(function () use ($id, $documentType, $class, $values): array {
            $request = PropertyRegistrationRequests::query()->lockForUpdate()->findOrFail($id);
            $this->ensurePending($request);

            $item = InventoryItems::query()->findOrFail((int) $values['inventoryItemId']);

            $this->form->initialize($documentType, $class);
            $claimedTaken = $this->numberTaken($request->property_number_claimed, $class);
            $taken = $claimedTaken ? $request->property_number_claimed : null;
            $this->form->to_name = (string) $request->custodian_name;
            [$this->form->location_area_id, $this->form->location_detail] = $this->locationFor($request->location_text);
            $this->form->lines[0] = [
                ...$this->form->lines[0],
                'quantity' => 1,
                'unit' => $item->unit ?: 'Unit',
                'unit_cost' => '0',
                'item_name' => $request->description,
                'brand' => $request->brand,
                'model' => $request->model,
                'serial_number' => $request->serial_number,
                'property_number' => $claimedTaken ? '' : (string) $request->property_number_claimed,
                'estimated_useful_life_years' => $item->default_useful_life_years,
            ];

            $document = $this->form->store();

            /** @var PropertyDocumentLines $line */
            $line = $document->lines()->orderBy('id')->firstOrFail();
            // The form never sets the item link, so set it here (audited).
            $line->update(['inventory_item_id' => $item->id]);

            $request->forceFill([
                'status' => RegistrationRequestStatus::Accepted,
                'inventory_item_id' => $item->id,
                'property_document_line_id' => $line->id,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ])->save();

            return [$document->id, $taken];
        });

        unset($this->requests);
        $this->reset('inventoryItemId');
        $this->resetValidation();

        if ($taken !== null) {
            Flux::toast(
                text: "Property number {$taken} is already used; enter one in the editor.",
                heading: 'Property number left blank',
                variant: 'warning',
            );
        }

        $this->dispatch('request-accepted', id: $id, documentId: $documentId);
        $this->dispatch('edit-property-document', id: $documentId);
    }

    /**
     * Reject a pending request with a reason.
     */
    public function reject(int $id, string $reason): void
    {
        $values = Validator::make(
            ['reason' => trim($reason)],
            ['reason' => ['required', 'string', 'min:5', 'max:1000']],
            ['reason.required' => 'Give a reason for rejecting this request.'],
        )->validate();

        DB::transaction(function () use ($id, $values): void {
            $request = PropertyRegistrationRequests::query()->lockForUpdate()->findOrFail($id);
            $this->ensurePending($request);

            AuditContext::withReason($values['reason'], fn () => $request->forceFill([
                'status' => RegistrationRequestStatus::Rejected,
                'reason' => $values['reason'],
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ])->save());
        });

        unset($this->requests);

        $this->dispatch('request-rejected', id: $id);
    }

    public function render(): View
    {
        return view('livewire.property-management.registration-requests');
    }

    /**
     * Whether the claimed property number (as typed, or with the ICS LV-/HV- lead) is already on a line.
     */
    private function numberTaken(?string $claimed, ?PropertyClass $class): bool
    {
        $claimed = trim((string) $claimed);

        if ($claimed === '') {
            return false;
        }

        $candidates = array_unique(array_map('mb_strtolower', [$claimed, PropertyDocumentLines::propertyNumberLead($class).$claimed]));

        return PropertyDocumentLines::query()
            ->whereIn(DB::raw('lower(property_number)'), $candidates)
            ->exists();
    }

    private function ensurePending(PropertyRegistrationRequests $request): void
    {
        if (! $request->isPending()) {
            throw ValidationException::withMessages(['request' => 'This request was already decided.']);
        }
    }

    /**
     * The request's location as a document stores it: the administrative area
     * and the location detail. "Accounting Section (AS), Room 2" gives that
     * area and "Room 2". Without exactly one matching area, the whole text is
     * the detail and the reviewer picks the area.
     *
     * @return array{int|null, string}
     */
    private function locationFor(?string $text): array
    {
        $text = trim((string) $text);

        if ($text === '') {
            return [null, ''];
        }

        try {
            $service = app(AdministrativeAreaService::class);
            $areas = $service->all();
        } catch (Throwable) {
            return [null, $text];
        }

        $parts = explode(',', $text);

        // Longest match first, so an area whose own name has a comma still matches.
        for ($length = count($parts); $length > 0; $length--) {
            $name = mb_strtolower(trim(implode(',', array_slice($parts, 0, $length))));

            if ($name === '') {
                continue;
            }

            $matches = $areas->filter(fn (array $area): bool => in_array($name, [
                mb_strtolower((string) ($area['name'] ?? '')),
                mb_strtolower((string) ($area['abbreviation'] ?? '')),
                mb_strtolower($service->shortLabel($area)),
            ], true));

            if ($matches->count() === 1) {
                return [(int) $matches->first()['id'], trim(implode(',', array_slice($parts, $length)))];
            }
        }

        return [null, $text];
    }
}
