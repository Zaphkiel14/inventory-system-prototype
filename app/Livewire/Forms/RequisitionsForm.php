<?php

namespace App\Livewire\Forms;

use App\Enums\RequisitionStatus;
use App\Models\InventoryItems;
use App\Models\Requisitions;
use App\Models\User;
use App\Notifications\NewRequisitionSubmitted;
use App\Notifications\RequisitionReceived;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use App\Services\Inventory\BatchCodeGenerator;
use Closure;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Form;
use Throwable;

/**
 * Submits a requisition request (from the public welcome page, so the
 * requester may not have an account). A request only records what is wanted:
 * approval decides how much is dispensed and issuance releases it, so this
 * form never touches stock.
 */
class RequisitionsForm extends Form
{
    public string $requester_name = '';

    public string $supervisor_name = '';

    /** Optional position/designation of the requester (RIS "Requested by"). */
    public string $requester_position = '';

    public string $requester_email = '';

    /** @var int|string|null administrative area id from the API */
    public $administrative_area_id = '';

    public string $purpose = '';

    /**
     * Line rows. `uid` is a stable key for the views' wire:key only: it is
     * never validated or saved.
     *
     * Rows come from the client, so keys and row types are not trusted until
     * validate() has normalised them.
     *
     * @var array<array-key, mixed>
     */
    public array $items = [];

    public function initialize(): void
    {
        $this->reset();
        $this->resetValidation();
        $this->addItem();
    }

    public function addItem(): void
    {
        $this->items[] = [
            'uid' => (string) Str::uuid(),
            'inventory_item_id' => '',
            'requested_qty' => '',
        ];
    }

    public function removeItem(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    /**
     * Rows replaced wholesale from the client may arrive without a uid; give
     * them one so the views' wire:key stays stable.
     */
    public function updatedItems(): void
    {
        $this->normalizeItems();

        foreach ($this->items as $index => $row) {
            if (blank($row['uid'] ?? null)) {
                $this->items[$index]['uid'] = (string) Str::uuid();
            }
        }
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function rules(): array
    {
        return [
            'requester_name' => ['required', 'string', 'max:255'],
            'supervisor_name' => ['required', 'string', 'max:255'],
            'requester_position' => ['nullable', 'string', 'max:255'],
            'administrative_area_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, Closure $fail) {
                    try {
                        $area = app(AdministrativeAreaService::class)->find((int) $value);
                    } catch (Throwable) {
                        $fail('Requesting areas could not be loaded. Please try again later.');

                        return;
                    }

                    if ($area === null) {
                        $fail('Select a valid requesting area.');
                    }
                },
            ],
            'requester_email' => ['nullable', 'email:rfc,dns', 'max:255'],
            'purpose' => ['required', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => [
                'required',
                'distinct',
                Rule::exists('inventory_items', 'id')->where('is_active', true),
            ],
            'items.*.requested_qty' => ['required', 'integer', 'min:1', 'max:1000000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function messages(): array
    {
        $messages = [
            'requester_name.required' => 'Enter your name.',
            'requester_name.max' => 'Your name is too long (255 characters at most).',
            'supervisor_name.required' => "Enter your supervisor's name.",
            'supervisor_name.max' => "Your supervisor's name is too long (255 characters at most).",
            'requester_position.max' => 'Your position is too long (255 characters at most).',
            'administrative_area_id.required' => 'Choose your requesting area.',
            'administrative_area_id.integer' => 'Choose your requesting area.',
            'requester_email.email' => 'Enter a valid email address, or leave it blank.',
            'requester_email.max' => 'Your email address is too long (255 characters at most).',
            'purpose.required' => 'Enter what the items are for.',
            'purpose.max' => 'Keep the purpose under 255 characters.',
            'items.required' => 'Add at least one item.',
            'items.min' => 'Add at least one item.',
        ];

        $n = 0;

        foreach (array_keys($this->items) as $i) {
            $n++;
            $messages["items.$i.inventory_item_id.required"] = "Choose an item on line $n.";
            $messages["items.$i.inventory_item_id.exists"] = "The item on line $n is no longer available. Choose another.";
            $messages["items.$i.inventory_item_id.distinct"] = 'This item is already on another line.';
            $messages["items.$i.requested_qty.required"] = "Enter a quantity on line $n.";
            $messages["items.$i.requested_qty.integer"] = "Enter a whole number quantity on line $n.";
            $messages["items.$i.requested_qty.min"] = "Enter a quantity of at least 1 on line $n.";
            $messages["items.$i.requested_qty.max"] = "The quantity on line $n is too large.";
        }

        return $messages;
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        $attributes = [
            'requester_name' => 'your name',
            'supervisor_name' => "immediate supervisor's name",
            'requester_email' => 'email address',
            'requester_position' => 'position',
            'administrative_area_id' => 'requesting area',
        ];

        $n = 0;

        foreach (array_keys($this->items) as $i) {
            $n++;
            $attributes["items.$i.inventory_item_id"] = "item (line $n)";
            $attributes["items.$i.requested_qty"] = "quantity (line $n)";
        }

        return $attributes;
    }

    /**
     * @param  array<string, mixed>|null  $rules
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $attributes
     * @return array<string, mixed>
     */
    public function validate($rules = null, $messages = [], $attributes = []): array
    {
        // Pasted addresses often carry stray spaces, which the email rule rejects.
        $this->requester_email = trim($this->requester_email);
        $this->normalizeItems();

        return parent::validate($rules, $messages, $attributes);
    }

    /**
     * A tampered request can send keyed or non-array rows. Re-list them by
     * position and turn junk rows into blank ones so validation reports them.
     */
    protected function normalizeItems(): void
    {
        $this->items = array_values(array_map(
            fn (mixed $row): array => is_array($row)
                ? $row
                : ['inventory_item_id' => '', 'requested_qty' => ''],
            $this->items,
        ));
    }

    public function store(): Requisitions
    {
        $this->validate();

        $codes = app(BatchCodeGenerator::class);
        $areas = app(AdministrativeAreaService::class);
        $area = $areas->find((int) $this->administrative_area_id);
        $division = $areas->divisionOf($area);

        $email = strtolower(trim($this->requester_email)) ?: null;

        $requisition = DB::transaction(function () use ($codes, $areas, $area, $division, $email) {
            // Snapshot what was on hand at submission so approvers can see
            // the stock picture the requester saw.
            $available = InventoryItems::query()
                ->whereKey(collect($this->items)->pluck('inventory_item_id'))
                ->withAvailableQty()
                ->pluck('available_qty', 'id');

            $requisition = Requisitions::create([
                'request_number' => $codes->requestNumber(),
                'tracking_code' => $codes->trackingCode(),
                'user_id' => Auth::id(),
                'requester_name' => trim($this->requester_name),
                'supervisor_name' => trim($this->supervisor_name),
                'requester_email' => $email,
                'administrative_area_id' => $area['id'],
                'designation' => $areas->label($area),
                'requester_position' => filled($this->requester_position) ? trim($this->requester_position) : null,
                'office_area_id' => $area['id'],
                'office' => $areas->shortLabel($area),
                'division_area_id' => $division['id'],
                'division' => $areas->shortLabel($division),
                'status' => RequisitionStatus::Pending,
                'purpose' => trim($this->purpose),
                'submitted_at' => now(),
            ]);

            foreach ($this->items as $row) {
                $requisition->items()->create([
                    'inventory_item_id' => $row['inventory_item_id'],
                    'requested_qty' => (int) $row['requested_qty'],
                    'available_qty' => (int) ($available[$row['inventory_item_id']] ?? 0),
                    'approved_qty' => null,
                    'released_qty' => 0,
                    'outstanding_qty' => 0,
                ]);
            }

            return $requisition;
        });

        if ($email !== null) {
            Notification::route('mail', $email)->notify(new RequisitionReceived($requisition));
        }

        $this->alertStaff($requisition);

        return $requisition;
    }

    /**
     * Tell opted-in staff a request is waiting, except whoever filed it.
     */
    protected function alertStaff(Requisitions $requisition): void
    {
        $recipients = User::query()
            ->where('is_active', true)
            ->where('notify_new_requests', true)
            ->when($requisition->user_id, fn ($query, $creatorId) => $query->whereKeyNot($creatorId))
            ->get();

        Notification::send($recipients, new NewRequisitionSubmitted($requisition));
    }
}
