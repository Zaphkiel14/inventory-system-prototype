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
use App\Support\AuditContext;
use Flux\Flux;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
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

    /** '' (all) or a RegistrationRequestStatus value. */
    #[Url]
    public string $status = 'pending';

    /** '' is newest first. */
    public string $sortBy = '';

    public string $sortDirection = 'asc';

    /** The Accept modal's item picker (an ICT item id, or ''); reset after a successful accept. */
    public string $inventoryItemId = '';

    /** Form object, used only to build the draft (never bound in the view). */
    public PropertyDocumentForm $form;

    public function updatedStatus(): void
    {
        $this->resetPage();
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
            $this->form->location_area_id = $this->areaFor($request->location_text);
            $this->form->location_detail = $this->form->location_area_id === null ? (string) $request->location_text : '';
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
     * The administrative area whose name, abbreviation or label equals the
     * text, when exactly one does; otherwise null.
     */
    private function areaFor(?string $text): ?int
    {
        $text = mb_strtolower(trim((string) $text));

        if ($text === '') {
            return null;
        }

        try {
            $areas = app(AdministrativeAreaService::class);
            $matches = $areas->all()->filter(fn (array $area): bool => in_array($text, array_filter([
                mb_strtolower((string) ($area['name'] ?? '')),
                mb_strtolower((string) ($area['abbreviation'] ?? '')),
                mb_strtolower($areas->shortLabel($area)),
            ]), true));
        } catch (Throwable) {
            return null;
        }

        return $matches->count() === 1 ? (int) $matches->first()['id'] : null;
    }
}
