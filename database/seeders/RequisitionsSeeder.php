<?php

namespace Database\Seeders;

use App\Enums\ApprovalDecision;
use App\Enums\AuditAction;
use App\Enums\InventoryTransactionType;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Enums\RequisitionStatus;
use App\Events\PropertyDocumentFinalized;
use App\Livewire\Forms\ApprovalsForm;
use App\Livewire\Forms\IssuancesForm;
use App\Livewire\Forms\PropertyDocumentForm;
use App\Models\AuditLogs;
use App\Models\InventoryBatches;
use App\Models\InventoryItems;
use App\Models\InventoryTransactions;
use App\Models\IssuedPropertyUnits;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\Requisitions;
use App\Models\StockIssuances;
use App\Models\User;
use App\Services\Inventory\BatchAllocator;
use App\Services\Inventory\BatchCodeGenerator;
use App\Services\Property\PropertyClassifier;
use App\Services\Property\PropertyDocumentDrafter;
use App\Support\PropertySettings;
use Closure;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Requisitions in every status, mixing property items (PropertyItemsSeeder)
 * with consumables, and the RIS, ICS and PAR records that follow from them.
 *
 * Each step mirrors the form that does it in the app: RequisitionsForm
 * (request), ApprovalsForm (approve with the RIS header, reject),
 * IssuancesForm::store() (release: BatchAllocator plan, batch draws, ledger
 * rows, issued property units, line and status updates), the
 * PropertyDocumentDrafter, and PropertyDocumentForm (finalize, status
 * change). Only issuance moves stock.
 *
 * Steps run in date order at their own point in time (Carbon test-now), so
 * numbers, timestamps and ledger balances read as real history. Consumables
 * are picked from items with no delivery in that window, so no release draws
 * on stock received after it.
 *
 * DatabaseSeeder runs with model events off, so the hooks these writes would
 * normally trigger are done here instead: tracking codes, normalized serials,
 * and audit rows for created, updated, finalized and status-changed property
 * documents and lines.
 */
class RequisitionsSeeder extends Seeder
{
    /** How far back the seeded requisition activity starts, in days. */
    private const WINDOW_DAYS = 12;

    /** Designation of the staff member who releases stock. */
    private const RELEASED_BY_DESIGNATION = 'Supply Officer III';

    /** @var array{name: string, designation: string} */
    private const APPROVER = ['name' => 'Dr. Ernesto P. Delgado', 'designation' => 'Medical Center Chief II'];

    private const FUND_CLUSTER = '01';

    /**
     * Requesting offices, with plausible division/office snapshots (the
     * administrative-areas API is never called while seeding). location_detail is
     * where the office keeps the property it is issued.
     *
     * @var array<string, array{division: string, office: string, requester: string, position: string, rc_code: ?string, location_detail: string}>
     */
    private const OFFICES = [
        'it' => ['division' => 'Hospital Operations and Patient Support Service', 'office' => 'Information Technology Section', 'requester' => 'John Paul Reyes', 'position' => 'Computer Programmer II', 'rc_code' => '13-001-03-00016-07', 'location_detail' => 'Room 204, Server Room'],
        'er' => ['division' => 'Nursing Service', 'office' => 'Emergency Room', 'requester' => 'Maria Teresa Dela Cruz', 'position' => 'Nurse III', 'rc_code' => '13-001-03-00016-02', 'location_detail' => 'Triage Area'],
        'opd' => ['division' => 'Medical Service', 'office' => 'Outpatient Department', 'requester' => 'Dr. Ana Liza Santos', 'position' => 'Medical Officer III', 'rc_code' => null, 'location_detail' => 'Consultation Room 3'],
        'rad' => ['division' => 'Medical Service', 'office' => 'Department of Radiology', 'requester' => 'Dr. Carlo Mendoza', 'position' => 'Medical Specialist II', 'rc_code' => '13-001-03-00016-04', 'location_detail' => 'X-ray Room 1'],
        'eng' => ['division' => 'Hospital Operations and Patient Support Service', 'office' => 'Engineering and Facilities Management Section', 'requester' => 'Ramon Villanueva', 'position' => 'Engineer II', 'rc_code' => null, 'location_detail' => 'Maintenance Workshop'],
        'acct' => ['division' => 'Finance Service', 'office' => 'Accounting Section', 'requester' => 'Rowena Bautista', 'position' => 'Accountant II', 'rc_code' => '13-001-03-00016-09', 'location_detail' => 'Room 112'],
        'adm' => ['division' => 'Office of the Medical Center Chief', 'office' => 'Administrative Section', 'requester' => 'Liza Marie Garcia', 'position' => 'Administrative Officer III', 'rc_code' => null, 'location_detail' => 'Room 101'],
    ];

    /**
     * Brand, model and serial prefix of the units issued per property item
     * code. A null prefix means the units carry no serial number.
     *
     * @var array<string, array{brand: string, model: string, serial: ?string}>
     */
    private const UNIT_DETAILS = [
        'PRP-0001' => ['brand' => 'Ergodesk', 'model' => 'ED-220 Mesh', 'serial' => null],
        'PRP-0002' => ['brand' => 'Asahi', 'model' => 'SF-1680', 'serial' => 'ASF'],
        'PRP-0003' => ['brand' => 'Omron', 'model' => 'HEM-7120', 'serial' => '2025'],
        'PRP-0004' => ['brand' => 'Lenovo', 'model' => 'ThinkPad E14 Gen 5', 'serial' => 'PF4'],
        'PRP-0005' => ['brand' => 'Brother', 'model' => 'HL-L2375DW', 'serial' => 'E7S'],
        'PRP-0006' => ['brand' => 'Acer', 'model' => 'Veriton M4690G', 'serial' => 'DTV'],
        'PRP-0007' => ['brand' => 'Carrier', 'model' => 'Optima 2.0 HP Inverter', 'serial' => 'CRO'],
        'PRP-0008' => ['brand' => 'Mindray', 'model' => 'DP-10', 'serial' => 'MDP'],
        'PRP-0009' => ['brand' => 'Kipor', 'model' => 'KDE12STA', 'serial' => 'KDE'],
    ];

    private BatchCodeGenerator $codes;

    private BatchAllocator $allocator;

    private PropertyClassifier $classifier;

    private PropertyDocumentDrafter $drafter;

    private User $staff;

    private Carbon $base;

    /** @var Collection<string, InventoryItems> */
    private Collection $property;

    /** @var Collection<int, InventoryItems> */
    private Collection $consumables;

    /** @var array<string, Requisitions> */
    private array $requisitions = [];

    /** @var array<string, EloquentCollection<int, PropertyDocuments>> drafts per issuance key */
    private array $drafts = [];

    /** @var array<string, int> last number used per numbering series */
    private array $sequences = [];

    private int $serials = 0;

    public function run(BatchCodeGenerator $codes, BatchAllocator $allocator, PropertyClassifier $classifier, PropertyDocumentDrafter $drafter): void
    {
        $staff = User::query()->orderBy('id')->first();
        $property = InventoryItems::query()->where('is_property', true)->get()->keyBy('item_code');

        if ($staff === null || $property->count() < count(PropertyItemsSeeder::ITEMS)) {
            $this->command?->warn('No user or property items; skipping requisitions.');

            return;
        }

        $this->codes = $codes;
        $this->allocator = $allocator;
        $this->classifier = $classifier;
        $this->drafter = $drafter;
        $this->staff = $staff;
        $this->property = $property;
        $this->base = Carbon::now();
        $this->consumables = $this->consumablesUntouchedSince($this->base->copy()->subDays(self::WINDOW_DAYS + 1));

        $previousNow = Carbon::getTestNow();
        Auth::setUser($staff);

        try {
            foreach ($this->steps() as [$daysAgo, $hour, $step]) {
                Carbon::setTestNow($daysAgo === 0
                    ? $this->base->copy()->subHours(2)
                    : $this->base->copy()->subDays($daysAgo)->setTime($hour, 0));

                $step();
            }
        } finally {
            Carbon::setTestNow($previousNow);
            Auth::guard()->forgetUser();
        }
    }

    /**
     * The story, in date order: [days ago, hour, step].
     *
     *  r7  Issued over two releases (PAR ultrasound + generator, ICS printers and
     *      BP monitors, a consumable); the first release's documents are all
     *      finalized and its SPHV ICS later Returned; the second's PAR is
     *      finalized and its ICS left as drafts.
     *  r6  Partially issued (laptops, chairs, a consumable); drafts only.
     *  r3  Rejected.  r4  Cancelled.
     *  r8  Issued in one release; all documents finalized, the SPLV ICS later
     *      Transferred.
     *  r5  Approved with the full RIS header, nothing issued yet.
     *  r1, r2  Pending.
     *
     * @return list<array{int, int, Closure(): void}>
     */
    private function steps(): array
    {
        $p = fn (string $code): InventoryItems => $this->property[$code];
        $c = fn (int $index): ?InventoryItems => $this->consumables->get($index);

        return [
            [12, 9, fn () => $this->request('r7', 'rad', 'Equipment for the new satellite imaging room.', [[$p('PRP-0008'), 1], [$p('PRP-0009'), 1], [$p('PRP-0005'), 2], [$p('PRP-0003'), 6], [$c(2), 10]])],
            [11, 10, fn () => $this->approve('r7')],
            [10, 9, fn () => $this->request('r6', 'it', 'Workstations for the new billing and records staff.', [[$p('PRP-0004'), 3], [$p('PRP-0001'), 6], [$c(0), 20]])],
            [10, 14, fn () => $this->issue('r7', 'r7-1', [[$p('PRP-0008'), 1], [$p('PRP-0003'), 4], [$p('PRP-0005'), 1], [$c(2), 10]])],
            [9, 9, fn () => $this->approve('r6')],
            [9, 11, fn () => $this->request('r3', 'opd', 'Additional ultrasound unit for prenatal check-ups.', [[$p('PRP-0008'), 1]])],
            [9, 15, fn () => $this->finalizeAll('r7-1')],
            [8, 10, fn () => $this->reject('r3', 'No budget allocation for this quarter. Resubmit with the approved PPMP.')],
            [8, 13, fn () => $this->issue('r6', 'r6-1', [[$p('PRP-0004'), 2], [$p('PRP-0001'), 4], [$c(0), 10]])],
            [8, 15, fn () => $this->request('r8', 'acct', 'Furniture and equipment for the expanded Accounting office.', [[$p('PRP-0006'), 2], [$p('PRP-0002'), 3], [$p('PRP-0001'), 2], [$p('PRP-0007'), 1]])],
            [7, 9, fn () => $this->request('r4', 'adm', 'Printer for the records room.', [[$p('PRP-0005'), 1], [$c(1), 3]])],
            [7, 11, fn () => $this->cancel('r4')],
            [7, 14, fn () => $this->approve('r8')],
            [6, 10, fn () => $this->issue('r7', 'r7-2', [[$p('PRP-0009'), 1], [$p('PRP-0005'), 1], [$p('PRP-0003'), 2]])],
            [5, 9, fn () => $this->request('r5', 'er', 'Cooling and ventilation for the ER triage area.', [[$p('PRP-0007'), 1], [$p('PRP-0002'), 2], [$c(1), 10]])],
            [5, 11, fn () => $this->issue('r8', 'r8-1', [[$p('PRP-0006'), 2], [$p('PRP-0002'), 3], [$p('PRP-0001'), 2], [$p('PRP-0007'), 1]])],
            [5, 14, fn () => $this->finalize($this->draft('r7-2', PropertyDocumentType::Par))],
            [4, 10, fn () => $this->approve('r5')],
            [4, 15, fn () => $this->finalizeAll('r8-1')],
            [3, 10, fn () => $this->changeStatus($this->draft('r7-1', PropertyDocumentType::Ics, PropertyClass::Sphv), PropertyDocumentStatus::Returned, 'Printer returned to the Supply and Property Office after the section moved to a networked printer.')],
            [2, 10, fn () => $this->changeStatus($this->draft('r8-1', PropertyDocumentType::Ics, PropertyClass::Splv), PropertyDocumentStatus::Transferred, 'Chairs and fans transferred to the Budget Section after the office reorganisation.')],
            [1, 10, fn () => $this->request('r1', 'it', 'Replacement laptops for the IT help desk.', [[$p('PRP-0004'), 2], [$c(0), 5]])],
            [0, 0, fn () => $this->request('r2', 'eng', 'Office chairs and fans for the engineering workshop.', [[$p('PRP-0001'), 4], [$p('PRP-0002'), 2]])],
        ];
    }

    /*
     * Requisition stages
     */

    /**
     * A Pending request, as RequisitionsForm::store() creates it (with an
     * available-stock snapshot per line).
     *
     * @param  list<array{0: ?InventoryItems, 1: int}>  $lines
     */
    private function request(string $key, string $officeKey, string $purpose, array $lines): void
    {
        $office = self::OFFICES[$officeKey];
        $requested = [];

        foreach ($lines as [$item, $qty]) {
            if ($item !== null) {
                $requested[] = [$item, $qty];
            }
        }

        $this->requisitions[$key] = DB::transaction(function () use ($office, $purpose, $requested): Requisitions {
            $available = InventoryItems::query()
                ->whereKey(array_map(fn (array $line) => $line[0]->id, $requested))
                ->withAvailableQty()
                ->pluck('available_qty', 'id');

            $requisition = Requisitions::create([
                'request_number' => $this->codes->requestNumber(),
                'tracking_code' => $this->codes->trackingCode(),
                'user_id' => null,
                'requester_name' => $office['requester'],
                'supervisor_name' => null,
                'requester_email' => null,
                'administrative_area_id' => null,
                'designation' => "{$office['office']}, {$office['division']}",
                'requester_position' => $office['position'],
                'office_area_id' => null,
                'office' => $office['office'],
                'division_area_id' => null,
                'division' => $office['division'],
                'status' => RequisitionStatus::Pending,
                'purpose' => $purpose,
                'submitted_at' => now(),
            ]);

            foreach ($requested as [$item, $qty]) {
                $requisition->items()->create([
                    'inventory_item_id' => $item->id,
                    'requested_qty' => $qty,
                    'available_qty' => (int) ($available[$item->id] ?? 0),
                    'approved_qty' => null,
                    'released_qty' => 0,
                    'outstanding_qty' => 0,
                ]);
            }

            return $requisition;
        });
    }

    /**
     * Approve every line for what was requested, capped by uncommitted stock
     * (ApprovalsForm's pre-fill), and record the RIS header.
     */
    private function approve(string $key): void
    {
        $requisition = $this->requisitions[$key];

        DB::transaction(function () use ($requisition): void {
            $requisition = $this->lockPending($requisition);
            $lines = $requisition->items()->lockForUpdate()->get();
            $stock = ApprovalsForm::stockFor($lines->pluck('inventory_item_id'));
            $total = 0;

            foreach ($lines as $line) {
                $qty = min($line->requested_qty, $stock[$line->inventory_item_id]['free'] ?? 0);
                $total += $qty;

                $line->update([
                    'approved_qty' => $qty,
                    'outstanding_qty' => $qty - $line->released_qty,
                ]);
            }

            if ($total === 0) {
                throw new LogicException("Request {$requisition->request_number} has nothing free to approve.");
            }

            $risNumber = now()->format('Ym').sprintf('%02d', $this->next('ris|'.now()->format('Ym')));

            if (! PropertySettings::matchesPattern(PropertySettings::risPattern(), $risNumber)) {
                throw new LogicException("RIS No. {$risNumber} does not match the RIS pattern.");
            }

            $office = collect(self::OFFICES)->firstWhere('office', $requisition->office);

            $requisition->update([
                'status' => RequisitionStatus::Approved,
                'ris_number' => $risNumber,
                'fund_cluster' => self::FUND_CLUSTER,
                'rc_code' => $office['rc_code'] ?? null,
                'approved_by_name' => self::APPROVER['name'],
                'approved_by_designation' => self::APPROVER['designation'],
                'approved_on' => today()->toDateString(),
            ]);

            $requisition->approvals()->create([
                'user_id' => Auth::id(),
                'decision' => ApprovalDecision::Approved,
                'remarks' => null,
                'decided_at' => now(),
            ]);
        });
    }

    /**
     * ApprovalsForm::reject(): nothing approved, nothing outstanding.
     */
    private function reject(string $key, string $remarks): void
    {
        DB::transaction(function () use ($key, $remarks): void {
            $requisition = $this->lockPending($this->requisitions[$key]);

            $requisition->items()->update(['approved_qty' => 0, 'outstanding_qty' => 0]);
            $requisition->update(['status' => RequisitionStatus::Rejected]);

            $requisition->approvals()->create([
                'user_id' => Auth::id(),
                'decision' => ApprovalDecision::Rejected,
                'remarks' => $remarks,
                'decided_at' => now(),
            ]);
        });
    }

    /**
     * Withdrawn by the requester before anyone acted on it.
     */
    private function cancel(string $key): void
    {
        $requisition = $this->requisitions[$key];

        if (! $requisition->status->isCancellable()) {
            throw new LogicException("Request {$requisition->request_number} can no longer be cancelled.");
        }

        $requisition->update(['status' => RequisitionStatus::Cancelled, 'cancelled_at' => now()]);
    }

    /**
     * IssuancesForm::release(), with the units' brand, model and serial typed
     * in: plan every line first (BatchAllocator, FEFO/FIFO, never expired),
     * then draw the batches, log each draw in the ledger, record the property
     * units, and update the lines and the requisition status. Afterwards the
     * issuance's ICS/PAR drafts are made, as opening its documents does.
     *
     * @param  list<array{0: ?InventoryItems, 1: int}>  $release
     */
    private function issue(string $key, string $issuanceKey, array $release): void
    {
        $quantities = [];

        foreach ($release as [$item, $qty]) {
            if ($item !== null) {
                $quantities[$item->id] = $qty;
            }
        }

        $issuance = DB::transaction(function () use ($key, $quantities): StockIssuances {
            $requisition = Requisitions::query()->lockForUpdate()->findOrFail($this->requisitions[$key]->id);

            if (! in_array($requisition->status, IssuancesForm::RELEASABLE, true)) {
                throw new LogicException("Request {$requisition->request_number} has nothing left to release.");
            }

            $lines = $requisition->items()->with('inventoryItem')->orderBy('id')->lockForUpdate()->get();
            $plans = [];
            $taken = [];

            foreach ($lines as $line) {
                $qty = $quantities[$line->inventory_item_id] ?? 0;

                if ($qty === 0) {
                    continue;
                }

                if ($qty > $line->outstanding_qty || $line->inventoryItem === null) {
                    throw new LogicException("Only {$line->outstanding_qty} are outstanding on a line of {$requisition->request_number}.");
                }

                $plan = $this->allocator->allocate($line->inventoryItem, $qty, lock: true, taken: $taken);

                if ($plan['shortfall'] > 0) {
                    throw new LogicException("{$line->inventoryItem->name} is {$plan['shortfall']} short in usable stock.");
                }

                $plans[] = [$line, $line->inventoryItem, $qty, $plan['allocations']];
            }

            $issuance = $requisition->stockIssuances()->create([
                'user_id' => Auth::id(),
                'issuance_number' => $this->codes->issuanceNumber(),
                'released_by' => $this->staff->name,
                'released_by_designation' => self::RELEASED_BY_DESIGNATION,
                'received_by' => $requisition->requester_name,
                'received_by_designation' => $requisition->requester_position,
                'released_at' => now(),
                'remarks' => null,
            ]);

            foreach ($plans as [$line, $item, $qty, $allocations]) {
                $issuanceItem = $issuance->stockIssuanceItems()->create([
                    'requisition_item_id' => $line->id,
                    'released_qty' => $qty,
                ]);

                $balance = (int) InventoryBatches::query()
                    ->where('inventory_item_id', $line->inventory_item_id)
                    ->sum('remaining_qty');

                foreach ($allocations as ['batch' => $batch, 'quantity' => $take]) {
                    $draw = $issuanceItem->batches()->create(['batch_id' => $batch->id, 'quantity' => $take]);

                    if ($item->is_property) {
                        $class = $this->classifier->classify($item, (string) $batch->unit_cost);

                        for ($i = 0; $i < $take; $i++) {
                            $this->issuedUnit($draw->id, $item, (string) $batch->unit_cost, $class);
                        }
                    }

                    $batch->decrement('remaining_qty', $take);
                    $balance -= $take;

                    InventoryTransactions::create([
                        'inventory_item_id' => $line->inventory_item_id,
                        'batch_id' => $batch->id,
                        'user_id' => Auth::id(),
                        'type' => InventoryTransactionType::Issuance,
                        'quantity' => -$take,
                        'balance_after' => $balance,
                        'reference_type' => StockIssuances::class,
                        'reference_id' => $issuance->id,
                    ]);
                }

                $line->update([
                    'released_qty' => $line->released_qty + $qty,
                    'outstanding_qty' => $line->outstanding_qty - $qty,
                ]);
            }

            $requisition->update([
                'status' => $lines->sum('outstanding_qty') === 0
                    ? RequisitionStatus::Issued
                    : RequisitionStatus::PartiallyIssued,
            ]);

            return $issuance;
        });

        $drafts = $this->drafter->forIssuance($issuance);

        foreach ($drafts as $document) {
            $this->auditCreated($document);
            $document->lines->each(fn (PropertyDocumentLines $line) => $this->auditCreated($line));
        }

        $this->drafts[$issuanceKey] = $drafts;
    }

    /**
     * One issued unit, with its cost and class from the batch it was drawn
     * from. The normalized serial is set here because the model's saving
     * hook is off while DatabaseSeeder runs.
     */
    private function issuedUnit(int $drawId, InventoryItems $item, string $unitCost, PropertyClass $class): void
    {
        $details = self::UNIT_DETAILS[$item->item_code] ?? ['brand' => null, 'model' => null, 'serial' => null];
        $serial = $details['serial'] === null ? null : $details['serial'].sprintf('%06d', ++$this->serials);

        $unit = new IssuedPropertyUnits([
            'stock_issuance_batch_id' => $drawId,
            'inventory_item_id' => $item->id,
            'brand' => $details['brand'],
            'model' => $details['model'],
            'serial_number' => $serial,
            'unit_cost' => $unitCost,
            'property_class' => $class,
        ]);

        $unit->serial_number_normalized = IssuedPropertyUnits::normalizeSerial($serial);
        $unit->save();
    }

    private function lockPending(Requisitions $requisition): Requisitions
    {
        $requisition = Requisitions::query()->lockForUpdate()->findOrFail($requisition->id);

        if ($requisition->status !== RequisitionStatus::Pending) {
            throw new LogicException("Request {$requisition->request_number} is no longer pending.");
        }

        return $requisition;
    }

    /*
     * ICS / PAR
     */

    private function finalizeAll(string $issuanceKey): void
    {
        foreach ($this->drafts[$issuanceKey] as $document) {
            $this->finalize($document);
        }
    }

    /**
     * PropertyDocumentForm::finalize() with the numbers typed in: the
     * document number on its pattern, a property number per line, then status
     * Active, finalized_at and renewal_due_on. PropertyDocumentFinalized fires
     * after the commit, so CreatePropertyTags queues the Pending tags. The
     * rules finalize() enforces are checked here and fail loudly.
     */
    private function finalize(PropertyDocuments $document): void
    {
        DB::transaction(function () use ($document): void {
            $document = PropertyDocuments::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->isFinalized()) {
                throw new LogicException("{$document->label()} is already finalized.");
            }

            $isIcs = $document->type === PropertyDocumentType::Ics;
            $month = now()->format('Y-m');
            $number = $isIcs
                ? strtoupper((string) $document->ics_class?->value).'-'.$month.'-'.sprintf('%03d', $this->next("ics|{$document->ics_class?->value}|{$month}"))
                : $month.'-'.sprintf('%03d', $this->next("par|{$month}"));

            if (! PropertySettings::matchesPattern($isIcs ? PropertySettings::icsPattern() : PropertySettings::parPattern(), $number)) {
                throw new LogicException("{$number} does not match the {$document->type->value} pattern.");
            }

            $office = collect(self::OFFICES)->firstWhere('office', $document->requisition?->office);

            $this->auditedUpdate($document, [
                'document_number' => $number,
                'document_date' => today()->toDateString(),
                'fund_cluster' => $document->fund_cluster ?? self::FUND_CLUSTER,
                // The area id stays null, as on the seeded requisitions.
                'location' => $document->requisition?->office,
                'location_detail' => $office['location_detail'] ?? null,
            ], AuditAction::Updated);

            foreach (['fund_cluster', 'location', 'from_name', 'from_position', 'to_name', 'to_position'] as $field) {
                if (blank($document->getAttribute($field))) {
                    throw new LogicException("{$document->label()} has no {$field}.");
                }
            }

            $prefix = PropertyDocumentLines::propertyNumberPrefix($document->ics_class);
            $expected = $isIcs ? $document->ics_class : PropertyClass::Ppe;

            foreach ($document->lines()->orderBy('id')->get() as $line) {
                if ($this->classifier->classifyCost((string) $line->unit_cost) !== $expected) {
                    throw new LogicException("A line of {$document->label()} costs {$line->unit_cost}, which is not {$expected?->value}.");
                }

                if ($line->date_acquired === null || ($isIcs && $line->estimated_useful_life_years === null)) {
                    throw new LogicException("A line of {$document->label()} has no date acquired or useful life.");
                }

                $sequence = sprintf('%04d', $this->next("property|{$prefix}|{$month}"));

                $this->auditedUpdate($line, [
                    'property_number' => ltrim("{$prefix}-{$month}-{$sequence}", '-'),
                ], AuditAction::Updated);
            }

            $this->auditedUpdate($document, [
                'status' => PropertyDocumentStatus::Active,
                'finalized_at' => now(),
                'renewal_due_on' => PropertyDocumentForm::renewalDueOn($document->document_date)->toDateString(),
            ], AuditAction::Finalized);

            PropertyDocumentFinalized::dispatch($document);
        });
    }

    /**
     * PropertyDocumentForm::changeStatus(): an Active document moves to one of
     * the allowed statuses, with the reason on its audit row.
     */
    private function changeStatus(PropertyDocuments $document, PropertyDocumentStatus $to, string $reason): void
    {
        if (! in_array($to, PropertyDocumentForm::STATUS_TARGETS, true)) {
            throw new LogicException("A document can't be marked {$to->value}.");
        }

        DB::transaction(function () use ($document, $to, $reason): void {
            $document = PropertyDocuments::query()->lockForUpdate()->findOrFail($document->id);

            if ($document->status !== PropertyDocumentStatus::Active) {
                throw new LogicException("{$document->label()} is not active.");
            }

            $this->auditedUpdate($document, ['status' => $to], AuditAction::StatusChanged, $reason);
        });
    }

    /**
     * The issuance's document of this kind, as the drafter made it.
     */
    private function draft(string $issuanceKey, PropertyDocumentType $type, ?PropertyClass $icsClass = null): PropertyDocuments
    {
        $document = $this->drafts[$issuanceKey]->first(
            fn (PropertyDocuments $document) => $document->type === $type && $document->ics_class === $icsClass,
        );

        if ($document === null) {
            throw new LogicException("Issuance {$issuanceKey} has no {$type->value} {$icsClass?->value} document.");
        }

        return $document;
    }

    /*
     * Helpers
     */

    /**
     * Update a model and write the audit row its Auditable hook would: the
     * changed attributes (timestamps left out), their old values, the action
     * and the reason.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function auditedUpdate(Model $model, array $attributes, AuditAction $action, ?string $reason = null): void
    {
        $model->fill($attributes);

        $changed = array_diff_key($model->getDirty(), array_flip([$model->getCreatedAtColumn(), $model->getUpdatedAtColumn()]));
        $old = array_intersect_key($model->getRawOriginal(), $changed);

        $model->save();

        if ($changed !== []) {
            AuditLogs::record($action, $model, $old, array_intersect_key($model->getAttributes(), $changed), $reason);
        }
    }

    /**
     * The "created" audit row the Auditable hook would have written.
     */
    private function auditCreated(Model $model): void
    {
        AuditLogs::record(AuditAction::Created, $model, [], array_diff_key($model->getAttributes(), array_flip([
            $model->getKeyName(),
            $model->getCreatedAtColumn(),
            $model->getUpdatedAtColumn(),
        ])));
    }

    /**
     * Non-perishable consumables with plenty of usable stock and no delivery
     * since $since, so releases back-dated into the seeding window never draw
     * stock that hadn't arrived yet.
     *
     * @return Collection<int, InventoryItems>
     */
    private function consumablesUntouchedSince(Carbon $since): Collection
    {
        return InventoryItems::query()
            ->where('is_property', false)
            ->where('is_active', true)
            ->where('requires_expiry', false)
            ->whereNotIn('id', InventoryBatches::query()->where('received_at', '>=', $since)->select('inventory_item_id'))
            ->withAvailableQty()
            ->get()
            ->filter(fn (InventoryItems $item) => (int) $item->available_qty >= 30)
            ->shuffle()
            ->take(3)
            ->values();
    }

    private function next(string $series): int
    {
        return $this->sequences[$series] = ($this->sequences[$series] ?? 0) + 1;
    }
}
