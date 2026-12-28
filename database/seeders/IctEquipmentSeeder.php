<?php

namespace Database\Seeders;

use App\Enums\AuditAction;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyDocumentType;
use App\Events\PropertyDocumentFinalized;
use App\Livewire\Forms\PropertyDocumentForm;
use App\Models\InventoryCategories;
use App\Models\InventoryItems;
use App\Models\IssuedPropertyUnits;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\User;
use App\Services\AdministrativeAreas\AdministrativeAreaService;
use App\Services\Property\PropertyClassifier;
use App\Support\AuditContext;
use App\Support\IntegrationSettings;
use App\Support\PropertySettings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;
use Throwable;

/**
 * Fake ICT equipment for the PMSS integration to sync: UNIT_COUNT units on
 * finalized, hand-encoded ICS and PAR documents (existing property), one unit
 * per line. It only adds rows: no batches, ledger rows or stock movement, and
 * existing items, documents and lines are left as they are.
 *
 * Run it alone (it is not part of DatabaseSeeder), never in production:
 * php artisan db:seed --class=IctEquipmentSeeder
 *
 * Every choice is index-based, so runs on the same data give the same result.
 */
class IctEquipmentSeeder extends Seeder
{
    /** Document lines added, one unit each. */
    public const UNIT_COUNT = 300;

    private const MAX_OFFICES = 40;

    private const DOCUMENT_DAYS = 900;

    private const ACQUIRED_DAYS = 2190;

    private const USEFUL_LIFE_YEARS = 5;

    /** Lines per document, repeated. */
    private const LINE_COUNTS = [3, 2, 4, 1, 3, 2, 4, 3];

    /** The class of each document, repeated. */
    private const CLASS_CYCLE = [
        PropertyClass::Sphv, PropertyClass::Splv, PropertyClass::Sphv, PropertyClass::Sphv, PropertyClass::Splv,
        PropertyClass::Sphv, PropertyClass::Ppe, PropertyClass::Sphv, PropertyClass::Splv, PropertyClass::Sphv,
    ];

    /** Units moved off Active for each of these statuses (at least). */
    private const UNITS_PER_STATUS = 8;

    private const STATUS_REASONS = [
        'disposed' => 'Beyond economical repair; disposed of after inspection.',
        'transferred' => 'Transferred to another accountable person after an office reorganization.',
        'returned' => 'Returned to the Supply Office after a replacement unit was issued.',
    ];

    /**
     * The catalogue. "reuse" is the PropertyItemsSeeder code used when that
     * item exists; "code" is the item code otherwise. A variant is
     * [brand, model, unit cost in pesos, serial prefix].
     *
     * @var list<array{code: string, reuse: ?string, name: string, unit: string, type: string, weight: int, variants: list<array{string, string, int, string}>}>
     */
    private const CATALOGUE = [
        ['code' => 'ICT-0001', 'reuse' => null, 'name' => 'Server, Rack-mounted', 'unit' => 'Unit', 'type' => 'Server', 'weight' => 3, 'variants' => [
            ['Dell', 'PowerEdge R350', 189500, 'DPE'], ['HPE', 'ProLiant DL380 Gen10', 268000, 'SGH'], ['Lenovo', 'ThinkSystem SR250 V2', 145800, 'J30'],
        ]],
        ['code' => 'ICT-0002', 'reuse' => null, 'name' => 'Network Switch, 24-port', 'unit' => 'Unit', 'type' => 'Network Switch', 'weight' => 6, 'variants' => [
            ['TP-Link', 'TL-SG1024D', 4450, 'TPS'], ['D-Link', 'DGS-1024A', 4180, 'DLS'], ['Cisco', 'CBS250-24T-4G', 17800, 'FOC'],
            ['Aruba', 'Instant On 1930 24G', 15600, 'CNA'], ['Cisco', 'Catalyst 9300-24T', 178500, 'FCW'],
        ]],
        ['code' => 'ICT-0003', 'reuse' => null, 'name' => 'Wireless Router, Dual-band', 'unit' => 'Unit', 'type' => 'Router', 'weight' => 5, 'variants' => [
            ['TP-Link', 'Archer C6', 2350, 'TPR'], ['MikroTik', 'hAP ac2', 4200, 'MTK'], ['Ubiquiti', 'Dream Router', 13500, 'UBN'], ['Cisco', 'RV345P', 21400, 'PSZ'],
        ]],
        ['code' => 'ICT-0004', 'reuse' => null, 'name' => 'UPS, 650VA Line-interactive', 'unit' => 'Unit', 'type' => 'UPS', 'weight' => 10, 'variants' => [
            ['APC', 'Back-UPS BX650LI', 3650, '9B2'], ['CyberPower', 'UT650EG', 3100, 'CPS'], ['Eaton', '5E 650i', 3400, 'G11'],
        ]],
        ['code' => 'ICT-0005', 'reuse' => null, 'name' => 'UPS, 3 kVA Rack-mount', 'unit' => 'Unit', 'type' => 'UPS', 'weight' => 2, 'variants' => [
            ['APC', 'Smart-UPS SRT 3000', 92500, 'AS2'], ['Eaton', '9PX 3000', 86400, 'G20'],
        ]],
        ['code' => 'ICT-0006', 'reuse' => null, 'name' => 'Document Scanner, A4 Duplex', 'unit' => 'Unit', 'type' => 'Scanner', 'weight' => 4, 'variants' => [
            ['Fujitsu', 'fi-7160', 46500, 'A3E'], ['Epson', 'DS-530 II', 22800, 'X6B'], ['Canon', 'imageFORMULA DR-C225 II', 24300, 'GKL'], ['Brother', 'ADS-2200', 18900, 'U64'],
        ]],
        ['code' => 'ICT-0007', 'reuse' => null, 'name' => 'Multimedia Projector', 'unit' => 'Unit', 'type' => 'Projector', 'weight' => 4, 'variants' => [
            ['Epson', 'EB-X51', 29800, 'X8J'], ['BenQ', 'MX560', 27500, 'PDR'], ['ViewSonic', 'PA503X', 24900, 'WEA'], ['Epson', 'EB-L630U', 148000, 'XAH'],
        ]],
        ['code' => 'ICT-0008', 'reuse' => null, 'name' => 'All-in-One Desktop Computer', 'unit' => 'Unit', 'type' => 'Desktop Computer', 'weight' => 5, 'variants' => [
            ['HP', 'ProOne 440 G9', 44800, '8CC'], ['Lenovo', 'ThinkCentre neo 30a', 41500, 'MP2'], ['Dell', 'OptiPlex 7410 AIO', 58900, 'DAO'],
        ]],
        ['code' => 'ICT-0009', 'reuse' => null, 'name' => 'Multifunction Inkjet Printer', 'unit' => 'Unit', 'type' => 'Printer', 'weight' => 7, 'variants' => [
            ['Canon', 'PIXMA E410', 3450, 'KMJ'], ['HP', 'DeskJet Ink Advantage 2775', 4150, 'CN2'], ['Epson', 'EcoTank L3250', 9200, 'X8H'], ['Brother', 'DCP-T520W', 10400, 'E81'],
        ]],
        ['code' => 'ICT-0010', 'reuse' => 'PRP-0004', 'name' => 'Laptop Computer 14"', 'unit' => 'Unit', 'type' => 'Laptop', 'weight' => 9, 'variants' => [
            ['Lenovo', 'ThinkPad E14 Gen 5', 43800, 'PF5'], ['Dell', 'Latitude 3440', 45900, 'DL3'], ['HP', 'ProBook 440 G10', 47200, '5CD'],
            ['ASUS', 'ExpertBook B1402', 34500, 'RAN'], ['Acer', 'TravelMate P214', 36800, 'NXV'],
        ]],
        ['code' => 'ICT-0011', 'reuse' => 'PRP-0005', 'name' => 'Laser Printer, Monochrome', 'unit' => 'Unit', 'type' => 'Printer', 'weight' => 6, 'variants' => [
            ['Brother', 'HL-L2375DW', 13200, 'E7T'], ['HP', 'LaserJet Pro M404dn', 19800, 'PHB'], ['Canon', 'imageCLASS LBP236dw', 17400, 'MGX'],
        ]],
        ['code' => 'ICT-0012', 'reuse' => 'PRP-0006', 'name' => 'Desktop Computer Set', 'unit' => 'Set', 'type' => 'Desktop Computer', 'weight' => 10, 'variants' => [
            ['Acer', 'Veriton M4690G', 39400, 'DTW'], ['Dell', 'OptiPlex 7010 Tower', 42600, 'DOT'], ['HP', 'ProDesk 400 G9', 40800, '4CE'],
            ['Lenovo', 'ThinkCentre M70t', 38900, 'PC2'], ['Dell', 'Precision 3660 Workstation', 78500, 'DPW'],
        ]],
    ];

    private const FIRST_NAMES = [
        'Maria', 'Jose', 'Ana', 'Juan', 'Rosalie', 'Mark', 'Kristine', 'John Paul', 'Liza', 'Ramon',
        'Jennifer', 'Michael', 'Rowena', 'Christian', 'Grace', 'Joel', 'Maricel', 'Dennis', 'Aileen', 'Renato',
        'Sheryl', 'Arnel', 'Jocelyn', 'Rodel', 'Charmaine', 'Edwin', 'Lourdes', 'Jerome', 'Marites', 'Alvin',
    ];

    private const LAST_NAMES = [
        'Abad', 'Aguilar', 'Alcantara', 'Aquino', 'Bautista', 'Cabrera', 'Castillo', 'Cinco', 'Corpuz', 'Cruz',
        'Daya', 'Dela Cruz', 'Domingo', 'Enriquez', 'Espina', 'Fernandez', 'Flores', 'Garcia', 'Gonzales', 'Lagunzad',
        'Lim', 'Macaraeg', 'Magbanua', 'Manalo', 'Mendoza', 'Navarro', 'Ocampo', 'Padilla', 'Pascual', 'Quijano',
        'Ramos', 'Reyes', 'Rivera', 'Salazar', 'Santiago', 'Santos', 'Sison', 'Tan', 'Tolentino', 'Villanueva', 'Yu',
    ];

    private const NURSING_POSITIONS = ['Nurse II', 'Nurse III', 'Nurse IV', 'Nurse V'];

    private const POSITIONS = [
        'Administrative Officer III', 'Administrative Officer V', 'Medical Officer III', 'Medical Specialist II',
        'Medical Technologist II', 'Radiologic Technologist II', 'Pharmacist II', 'Accountant II',
        'Computer Programmer II', 'Information Technology Officer I', 'Social Welfare Officer II',
        'Nutritionist-Dietitian II', 'Engineer II', 'Supply Officer II',
    ];

    private const ROOMS = ['Room 101', 'Room 204', 'Main Office', 'Nurse Station', 'Records Area', 'Front Desk', 'Room 112', 'Staff Room'];

    /** The "Received from" / "Issued by" signatory. */
    private const ISSUER = ['name' => 'Rogelio M. Abad', 'position' => 'Supply Officer III'];

    private const FUND_CLUSTER = '01';

    /** @var array<string, int> highest number used per numbering series */
    private array $sequences = [];

    /** @var array<string, true> normalized serial numbers already taken */
    private array $serials = [];

    private int $serialNumber = 0;

    public function run(AdministrativeAreaService $areas, PropertyClassifier $classifier): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('IctEquipmentSeeder writes fake data and must not run in production.');
        }

        if (InventoryItems::query()->where('item_code', 'like', 'ICT-%')->exists()) {
            $this->command?->warn('ICT- items already exist; nothing written.');

            return;
        }

        $user = User::query()->where('is_active', true)->orderByDesc('is_admin')->orderBy('id')->first();
        $categoryId = IntegrationSettings::ictCategoryId();

        if ($user === null || $categoryId === null || ! InventoryCategories::query()->whereKey($categoryId)->exists()) {
            $this->command?->warn('No active user or ICT category; nothing written.');

            return;
        }

        $offices = $this->offices($areas);

        if ($offices === []) {
            $this->command?->warn('No office list from the administrative areas API; nothing written.');

            return;
        }

        $previousUser = Auth::user();
        Auth::setUser($user);

        try {
            DB::transaction(function () use ($classifier, $categoryId, $offices): void {
                $this->sequences = [];
                $this->serialNumber = 0;
                $this->loadTakenNumbers();

                $documents = $this->createDocuments($classifier, $this->items($categoryId), $offices);

                foreach ($documents as $document) {
                    $this->finalize($document);
                }

                $this->moveSomeOffActive($documents);
            });
        } finally {
            if ($previousUser === null) {
                Auth::guard()->forgetUser();
            } else {
                Auth::setUser($previousUser);
            }
        }
    }

    /**
     * Up to MAX_OFFICES areas spread evenly over the list, each with the
     * person accountable there. Empty when there is no list.
     *
     * @return list<array{id: int, location: string, detail: string, name: string, position: string}>
     */
    private function offices(AdministrativeAreaService $areas): array
    {
        try {
            $all = $areas->all()
                ->filter(fn (array $area): bool => isset($area['id']) && filled($area['name'] ?? null))
                ->sortBy('id')
                ->values();
        } catch (Throwable $e) {
            report($e);

            return [];
        }

        $count = min($all->count(), self::MAX_OFFICES);
        $offices = [];

        for ($i = 0; $i < $count; $i++) {
            $area = $all[intdiv($i * $all->count(), $count)];
            $nursing = preg_match('/nurs|ward|emergency|operating|delivery|intensive|\bcare\b/i', (string) $area['name']) === 1;
            $positions = $nursing ? self::NURSING_POSITIONS : self::POSITIONS;

            $offices[] = [
                'id' => (int) $area['id'],
                'location' => $areas->shortLabel($area),
                'detail' => self::ROOMS[$i % count(self::ROOMS)],
                'name' => self::FIRST_NAMES[$i % count(self::FIRST_NAMES)]
                    .' '.chr(65 + ($i * 5) % 26).'. '
                    .self::LAST_NAMES[($i * 7) % count(self::LAST_NAMES)],
                'position' => $positions[$i % count($positions)],
            ];
        }

        return $offices;
    }

    /**
     * The catalogue's items, in catalogue order: reused where the property
     * item exists, else created. All are filed under the ICT category.
     *
     * @return list<InventoryItems>
     */
    private function items(int $categoryId): array
    {
        $items = [];

        foreach (self::CATALOGUE as $spec) {
            $item = $spec['reuse'] === null
                ? null
                : InventoryItems::query()->where('item_code', $spec['reuse'])->where('is_property', true)->first();

            $item ??= InventoryItems::create([
                'item_code' => $spec['code'],
                'name' => $spec['name'],
                'unit' => $spec['unit'],
                'requires_expiry' => false,
                // These records hold no stock, so there is nothing to reorder.
                'minimum_stock' => 0,
                'reorder_level' => 0,
                'is_active' => true,
                'is_property' => true,
                'default_useful_life_years' => self::USEFUL_LIFE_YEARS,
            ]);

            $item->inventoryCategory()->syncWithoutDetaching([$categoryId]);
            $items[] = $item;
        }

        return $items;
    }

    /**
     * The variants of each class, weighted, mixing the items.
     *
     * @param  list<InventoryItems>  $items
     * @return array<string, list<array{item: InventoryItems, type: string, brand: string, model: string, cost: int, serial: string}>>
     */
    private function pools(PropertyClassifier $classifier, array $items): array
    {
        $byClass = [];

        foreach (self::CATALOGUE as $i => $spec) {
            foreach ($spec['variants'] as [$brand, $model, $cost, $serial]) {
                $class = $classifier->classify($items[$i], $this->money($cost))->value;

                $byClass[$class][$i][] = [
                    'item' => $items[$i], 'type' => $spec['type'], 'brand' => $brand,
                    'model' => $model, 'cost' => $cost, 'serial' => $serial,
                ];
            }
        }

        $pools = [];
        $rounds = max(array_column(self::CATALOGUE, 'weight'));

        foreach ($byClass as $class => $variantsByItem) {
            for ($round = 0; $round < $rounds; $round++) {
                foreach ($variantsByItem as $i => $variants) {
                    if ($round < self::CATALOGUE[$i]['weight']) {
                        $pools[$class][] = $variants[$round % count($variants)];
                    }
                }
            }
        }

        return $pools;
    }

    /**
     * Draft documents, oldest first, holding UNIT_COUNT lines between them.
     *
     * @param  list<InventoryItems>  $items
     * @param  list<array{id: int, location: string, detail: string, name: string, position: string}>  $offices
     * @return list<PropertyDocuments>
     */
    private function createDocuments(PropertyClassifier $classifier, array $items, array $offices): array
    {
        $pools = $this->pools($classifier, $items);
        $cycle = array_values(array_filter(self::CLASS_CYCLE, fn (PropertyClass $class): bool => isset($pools[$class->value])));

        if ($cycle === []) {
            throw new LogicException('No catalogue cost fits any property class under the current thresholds.');
        }

        $lineCounts = $this->lineCounts();
        $documents = [];
        $drawn = [];
        $unit = 0;

        foreach ($lineCounts as $d => $lineCount) {
            $class = $cycle[$d % count($cycle)];
            $office = $offices[$d % count($offices)];
            $daysAgo = self::DOCUMENT_DAYS - intdiv($d * self::DOCUMENT_DAYS, count($lineCounts));
            $date = CarbonImmutable::today()->subDays($daysAgo);
            $type = $classifier->suggestedForm($class) ?? throw new LogicException("No document for {$class->value}.");
            $icsClass = $type === PropertyDocumentType::Ics ? $class : null;

            $document = PropertyDocuments::create([
                'type' => $type,
                'ics_class' => $icsClass,
                'document_number' => $this->documentNumber($type, $icsClass, $date),
                'fund_cluster' => self::FUND_CLUSTER,
                'document_date' => $date->toDateString(),
                'iar_number' => 'IAR-'.$date->format('Y-m').'-'.sprintf('%03d', $d + 1),
                'from_name' => self::ISSUER['name'],
                'from_position' => self::ISSUER['position'],
                'from_date' => $date->toDateString(),
                'to_name' => $office['name'],
                'to_position' => $office['position'],
                'to_date' => $date->toDateString(),
                'location_area_id' => $office['id'],
                'location' => $office['location'],
                'location_detail' => $office['detail'],
            ]);

            $pool = $pools[$class->value];

            for ($line = 0; $line < $lineCount; $line++, $unit++) {
                $drawn[$class->value] = ($drawn[$class->value] ?? -1) + 1;
                $variant = $pool[$drawn[$class->value] % count($pool)];
                // Small price differences between purchases; too small to change the class.
                $cost = $this->money($variant['cost'] + ($unit % 4) * 25);
                $acquiredDaysAgo = $daysAgo + ($unit * 131) % (self::ACQUIRED_DAYS - $daysAgo);

                $document->lines()->create([
                    'inventory_item_id' => $variant['item']->id,
                    'quantity' => 1,
                    'unit' => $variant['item']->unit,
                    'unit_cost' => $cost,
                    'item_name' => $variant['item']->name,
                    'item_type' => $variant['type'],
                    'brand' => $variant['brand'],
                    'model' => $variant['model'],
                    'serial_number' => $this->serial($variant['serial']),
                    'property_number' => $this->propertyNumber($icsClass, $date),
                    'estimated_useful_life_years' => self::USEFUL_LIFE_YEARS,
                    'date_acquired' => CarbonImmutable::today()->subDays($acquiredDaysAgo)->toDateString(),
                ]);
            }

            $documents[] = $document;
        }

        return $documents;
    }

    /**
     * The number of lines on each document: LINE_COUNTS repeated, the last
     * one cut so they add up to UNIT_COUNT.
     *
     * @return list<int>
     */
    private function lineCounts(): array
    {
        $repeats = (int) ceil(self::UNIT_COUNT / array_sum(self::LINE_COUNTS));
        $counts = [];
        $left = self::UNIT_COUNT;

        foreach (array_merge(...array_fill(0, $repeats, self::LINE_COUNTS)) as $count) {
            if ($left === 0) {
                break;
            }

            $counts[] = min($left, $count);
            $left -= min($left, $count);
        }

        return $counts;
    }

    /**
     * As PropertyDocumentForm::finalize() does it.
     */
    private function finalize(PropertyDocuments $document): void
    {
        AuditContext::as(AuditAction::Finalized, null, fn () => $document->update([
            'status' => PropertyDocumentStatus::Active,
            'finalized_at' => now(),
            'renewal_due_on' => PropertyDocumentForm::renewalDueOn($document->document_date)->toDateString(),
        ]));

        PropertyDocumentFinalized::dispatch($document);
    }

    /**
     * Mark every seventh document, oldest first, Disposed, then Transferred,
     * then Returned until each status holds UNITS_PER_STATUS units.
     *
     * @param  list<PropertyDocuments>  $documents
     */
    private function moveSomeOffActive(array $documents): void
    {
        $targets = [PropertyDocumentStatus::Disposed, PropertyDocumentStatus::Transferred, PropertyDocumentStatus::Returned];
        $units = 0;

        for ($d = 1; $d < count($documents) && $targets !== []; $d += 7) {
            $status = $targets[0];
            $document = $documents[$d];

            AuditContext::as(AuditAction::StatusChanged, self::STATUS_REASONS[$status->value], fn () => $document->update(['status' => $status]));

            $units += $document->lines()->count();

            if ($units >= self::UNITS_PER_STATUS) {
                array_shift($targets);
                $units = 0;
            }
        }
    }

    /**
     * Remember the serial numbers in use and the highest document and
     * property number of every series.
     */
    private function loadTakenNumbers(): void
    {
        $this->serials = [];

        $serials = PropertyDocumentLines::query()->whereNotNull('serial_number')->pluck('serial_number')
            ->concat(IssuedPropertyUnits::query()->whereNotNull('serial_number')->pluck('serial_number'));

        foreach ($serials as $serial) {
            $this->serials[(string) IssuedPropertyUnits::normalizeSerial($serial)] = true;
        }

        foreach (PropertyDocuments::query()->whereNotNull('document_number')->get(['type', 'document_number']) as $document) {
            $this->remember($document->type->value, (string) $document->document_number);
        }

        foreach (PropertyDocumentLines::query()->whereNotNull('property_number')->pluck('property_number') as $number) {
            $this->remember('property', $number);
        }
    }

    /**
     * Record a number such as "SPLV-2026-10-062", "LV-2026-10-0004" or
     * "2026-01-003" in its series. Numbers of another shape can't collide.
     */
    private function remember(string $kind, string $number): void
    {
        if (preg_match('/^(?:([A-Z]+)-)?(\d{4}-\d{2})-(\d+)$/i', trim($number), $matches) !== 1) {
            return;
        }

        $series = $kind.'|'.strtoupper($matches[1]).'|'.$matches[2];
        $this->sequences[$series] = max($this->sequences[$series] ?? 0, (int) $matches[3]);
    }

    private function documentNumber(PropertyDocumentType $type, ?PropertyClass $icsClass, CarbonImmutable $date): string
    {
        $prefix = strtoupper((string) $icsClass?->value);
        $month = $date->format('Y-m');
        $next = $this->next("{$type->value}|{$prefix}|{$month}");
        $number = ltrim($prefix.'-'.$month.'-'.sprintf('%03d', $next), '-');
        $pattern = $type === PropertyDocumentType::Ics ? PropertySettings::icsPattern() : PropertySettings::parPattern();

        if (! PropertySettings::matchesPattern($pattern, $number)) {
            throw new LogicException("{$number} does not match the {$type->value} pattern.");
        }

        return $number;
    }

    private function propertyNumber(?PropertyClass $icsClass, CarbonImmutable $date): string
    {
        $prefix = PropertyDocumentLines::propertyNumberPrefix($icsClass);
        $month = $date->format('Y-m');

        return PropertyDocumentLines::propertyNumberLead($icsClass)
            .$month.'-'.sprintf('%04d', $this->next("property|{$prefix}|{$month}"));
    }

    private function serial(string $prefix): string
    {
        do {
            $serial = $prefix.sprintf('%06d', 100000 + ++$this->serialNumber * 37);
            $normalized = (string) IssuedPropertyUnits::normalizeSerial($serial);
        } while (isset($this->serials[$normalized]));

        $this->serials[$normalized] = true;

        return $serial;
    }

    private function next(string $series): int
    {
        return $this->sequences[$series] = ($this->sequences[$series] ?? 0) + 1;
    }

    private function money(int $pesos): string
    {
        return number_format($pesos, 2, '.', '');
    }
}
