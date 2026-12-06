<?php

namespace App\Support\Onboarding;

use App\Enums\AdjustmentType;
use App\Enums\AuditAction;
use App\Enums\InventoryTransactionType;
use App\Enums\OnboardingStep;
use App\Enums\PropertyClass;
use App\Enums\PropertyDocumentStatus;
use App\Enums\PropertyTagStatus;
use App\Enums\ReceiptStatus;
use App\Enums\RequisitionStatus;
use App\Enums\StockStatus;
use App\Livewire\Configurations\StorageLocationForm;
use App\Livewire\Monitoring\ExpirationMonitoring;
use App\Services\Inventory\StockFigures;
use Carbon\CarbonImmutable;

/**
 * In-memory demo data for the onboarding tour: one story told across every
 * module, from an empty system to a printed property tag.
 *
 * Everything here is plain arrays of pre-formatted strings, ints and bools.
 * It never touches Eloquent, BatchCodeGenerator, TransactionReferences or any
 * service that writes, so walking the tour can't change stock, the ledger,
 * audit logs or send mail. Badges come as `*_label` / `*_color` pairs taken
 * from the real enums so the replicas never hard-code colours.
 */
final class DemoScenario
{
    public const CATEGORY = 'Medicines';

    public const SUPPLIER = 'Sample Pharma Supply';

    public const LOCATION = 'Main Pharmacy';

    public const MEDICINE = 'Paracetamol 500 mg';

    public const PROPERTY_ITEM = 'Laptop';

    /** A donated medicine whose only batch expired before anyone issued it. */
    public const EXPIRED_MEDICINE = 'Amoxicillin 500 mg';

    public const DR_NUMBER = 'DR-0001';

    /** The donation that brought in the Amoxicillin batch, 20 days ago. */
    public const DONATION_NUMBER = 'DON-0001';

    public const REQUESTER = 'Juan dela Cruz';

    public const OFFICE = 'Outpatient Department';

    public const STAFF = 'Demo Staff';

    public const APPROVER = 'Dr. Ana Reyes';

    /**
     * The demo data for one tour step.
     *
     * @return array<string, mixed>
     */
    public static function for(OnboardingStep $step): array
    {
        return match ($step) {
            OnboardingStep::Categories => self::categories(),
            OnboardingStep::Suppliers => self::suppliers(),
            OnboardingStep::StorageLocations => self::storageLocations(),
            OnboardingStep::Items => self::items(),
            OnboardingStep::Receiving => self::receiving(),
            OnboardingStep::Stocks => self::stocks(),
            OnboardingStep::Adjustments => self::adjustments(),
            OnboardingStep::Requests => self::requests(),
            OnboardingStep::Approvals => self::approvals(),
            OnboardingStep::Issuances => self::issuances(),
            OnboardingStep::PropertyDocuments => self::propertyDocuments(),
            OnboardingStep::PropertyTags => self::propertyTags(),
            OnboardingStep::StockMonitoring => self::stockMonitoring(),
            OnboardingStep::ExpirationMonitoring => self::expirationMonitoring(),
            OnboardingStep::TransactionHistory => self::transactionHistory(),
            OnboardingStep::StockReconciliation => self::stockReconciliation(),
            OnboardingStep::Reports => self::reports(),
            OnboardingStep::AuditLogs => self::auditLogs(),
            OnboardingStep::Users => self::users(),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public static function categories(): array
    {
        return [
            'rows' => [
                ['name' => self::CATEGORY, 'description' => 'Drugs and medicines dispensed by the pharmacy', 'is_active' => true],
                ['name' => 'IT Equipment', 'description' => 'Computers and peripherals tracked as property', 'is_active' => true],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function suppliers(): array
    {
        return [
            'rows' => [
                [
                    'name' => self::SUPPLIER,
                    'address' => '123 Rizal Avenue, Manila',
                    'contact_person' => 'Maria Santos',
                    'contact' => '0917 000 0000',
                    'email' => 'orders@samplepharma.test',
                    'notes' => 'Delivers every other Tuesday',
                    'deliveries' => 2,
                    'last_delivery' => self::date(-14),
                    'is_active' => true,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function storageLocations(): array
    {
        return [
            'rows' => [
                ['name' => self::LOCATION, 'type' => StorageLocationForm::TYPES[3], 'batches' => 4],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function items(): array
    {
        return [
            'rows' => [
                [
                    'item_code' => 'INV-0001',
                    'name' => self::MEDICINE,
                    'categories' => [self::CATEGORY],
                    'unit' => 'tablet',
                    'requires_expiry' => true,
                    'is_property' => false,
                    'default_useful_life_years' => null,
                    'minimum_stock' => 100,
                    'reorder_level' => 200,
                    'is_active' => true,
                ],
                [
                    'item_code' => 'INV-0002',
                    'name' => self::EXPIRED_MEDICINE,
                    'categories' => [self::CATEGORY],
                    'unit' => 'capsule',
                    'requires_expiry' => true,
                    'is_property' => false,
                    'default_useful_life_years' => null,
                    'minimum_stock' => 50,
                    'reorder_level' => 100,
                    'is_active' => true,
                ],
                [
                    'item_code' => 'PRP-0001',
                    'name' => self::PROPERTY_ITEM,
                    'categories' => ['IT Equipment'],
                    'unit' => 'unit',
                    'requires_expiry' => false,
                    'is_property' => true,
                    'default_useful_life_years' => 5,
                    'minimum_stock' => 1,
                    'reorder_level' => 1,
                    'is_active' => true,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function receiving(): array
    {
        return [
            'rows' => [
                [
                    'reference_number' => self::DR_NUMBER,
                    'is_donation' => false,
                    'supplier' => self::SUPPLIER,
                    'po_number' => 'PO-2026-0001',
                    'received_date' => self::date(-14),
                    'received_time' => '9:30 AM',
                    'received_by' => self::STAFF,
                    'batches' => 3,
                    'total_qty' => 502,
                    ...self::badge('status', ReceiptStatus::Complete),
                ],
                // The earlier donation of the Amoxicillin that has since expired.
                [
                    'reference_number' => self::DONATION_NUMBER,
                    'is_donation' => true,
                    'supplier' => self::SUPPLIER,
                    'po_number' => '—',
                    'received_date' => self::date(-20),
                    'received_time' => '8:45 AM',
                    'received_by' => self::STAFF,
                    'batches' => 1,
                    'total_qty' => 100,
                    ...self::badge('status', ReceiptStatus::Complete),
                ],
            ],
            'lines' => [
                ['item' => self::MEDICINE, 'batch_number' => self::batchNumber(1), 'lot_number' => self::lotNumber(1), 'qty' => 300, 'unit' => 'tablet', 'unit_cost' => '₱1.50', 'expiration_date' => self::date(25), 'location' => self::LOCATION],
                ['item' => self::MEDICINE, 'batch_number' => self::batchNumber(2), 'lot_number' => self::lotNumber(2), 'qty' => 200, 'unit' => 'tablet', 'unit_cost' => '₱1.50', 'expiration_date' => self::date(400), 'location' => self::LOCATION],
                ['item' => self::PROPERTY_ITEM, 'batch_number' => self::batchNumber(3), 'lot_number' => '—', 'qty' => 2, 'unit' => 'unit', 'unit_cost' => '₱55,000.00', 'expiration_date' => '—', 'location' => self::LOCATION],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function stocks(): array
    {
        $batch = fn (string $code, string $item, string $category, string $unit, int $remaining, int $received, string $batchNumber, string $lot, string $expiry, string $stateLabel, string $stateColor): array => [
            'item_code' => $code,
            'item' => $item,
            'category' => $category,
            'unit' => $unit,
            'remaining' => $remaining,
            'received' => $received,
            'pct' => (int) round($remaining / $received * 100),
            'state_label' => $stateLabel,
            'state_color' => $stateColor,
            'batch_number' => $batchNumber,
            'lot_number' => $lot,
            'reference_number' => self::DR_NUMBER,
            'supplier' => self::SUPPLIER,
            'location' => self::LOCATION,
            'received_at' => self::date(-14),
            'expiration_date' => $expiry,
        ];

        return [
            'batches' => [
                $batch('INV-0001', self::MEDICINE, self::CATEGORY, 'tablet', 240, 300, self::batchNumber(1), self::lotNumber(1), self::date(25), 'Expiring Soon', 'amber'),
                $batch('INV-0001', self::MEDICINE, self::CATEGORY, 'tablet', 200, 200, self::batchNumber(2), self::lotNumber(2), self::date(400), 'In Stock', 'green'),
                $batch('PRP-0001', self::PROPERTY_ITEM, 'IT Equipment', 'unit', 1, 2, self::batchNumber(3), '—', '—', 'In Stock', 'green'),
                [
                    ...$batch('INV-0002', self::EXPIRED_MEDICINE, self::CATEGORY, 'capsule', 100, 100, self::expiredBatchNumber(), self::expiredLotNumber(), self::date(-5), 'Expired', 'red'),
                    'reference_number' => self::DONATION_NUMBER,
                    'received_at' => self::date(-20),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function adjustments(): array
    {
        return [
            'rows' => [
                [
                    'date' => self::date(-10),
                    'time' => '2:15 PM',
                    ...self::badge('type', AdjustmentType::Damage),
                    'item' => self::MEDICINE,
                    'batch_number' => self::batchNumber(1),
                    'previous' => 300,
                    'change' => '-20',
                    'new' => 280,
                    'reason' => 'Blister packs crushed in transit',
                    'requested_by' => self::STAFF,
                    'approved_by' => self::APPROVER,
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function requests(): array
    {
        return [
            'rows' => [
                [
                    'request_number' => self::requestNumber(),
                    'submitted' => self::date(-3),
                    'submitted_time' => '10:05 AM',
                    'requested_by' => self::REQUESTER,
                    'office' => self::OFFICE,
                    'purpose' => 'Monthly outpatient supply',
                    'items' => 2,
                    'total_qty' => 41,
                    ...self::badge('status', RequisitionStatus::Pending),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function approvals(): array
    {
        return [
            'rows' => [
                [
                    'request_number' => self::requestNumber(),
                    'submitted' => self::date(-3),
                    'submitted_ago' => '3 days ago',
                    'requested_by' => self::REQUESTER,
                    'purpose' => 'Monthly outpatient supply',
                    'items' => 2,
                    'requested' => 41,
                    'approved' => null,
                    ...self::badge('status', RequisitionStatus::Pending),
                    'decided_by' => null,
                    'supervisor' => 'Dr. Ramon Cruz',
                ],
            ],
            'ris' => [
                'ris_number' => self::risNumber(),
                'fund_cluster' => '01',
                'division' => 'Medical Services',
                'office' => self::OFFICE,
                'rc_code' => '1001',
                'approver' => self::APPROVER,
                'approver_designation' => 'Chief of Hospital',
                'date_approved' => self::date(0),
            ],
            'lines' => [
                ['item' => self::MEDICINE, 'unit' => 'tablet', 'requested' => 40, 'stock_available' => 480, 'approved' => 40],
                ['item' => self::PROPERTY_ITEM, 'unit' => 'unit', 'requested' => 1, 'stock_available' => 2, 'approved' => 1],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function issuances(): array
    {
        return [
            'rows' => [
                [
                    'request_number' => self::requestNumber(),
                    'requested_by' => self::REQUESTER,
                    'approved_at' => self::date(-2),
                    'purpose' => 'Monthly outpatient supply',
                    'items' => 2,
                    'approved_qty' => 41,
                    'released' => 0,
                    'outstanding' => 41,
                    ...self::badge('status', RequisitionStatus::Approved),
                ],
            ],
            // One row per requisition line for the release modal. Nothing is
            // released yet, so on hand is the pre-release stock (as on approval).
            // Method follows BatchAllocator::methodFor(): FEFO when the item
            // requires expiry, otherwise FIFO.
            'lines' => [
                ['item' => self::MEDICINE, 'item_code' => 'INV-0001', 'unit' => 'tablet', 'method' => 'FEFO', 'requested' => 40, 'approved' => 40, 'released' => 0, 'outstanding' => 40, 'on_hand' => 480],
                ['item' => self::PROPERTY_ITEM, 'item_code' => 'PRP-0001', 'unit' => 'unit', 'method' => 'FIFO', 'requested' => 1, 'approved' => 1, 'released' => 0, 'outstanding' => 1, 'on_hand' => 2],
            ],
            'picks' => [
                ['item' => self::MEDICINE, 'batch_number' => self::batchNumber(1), 'expiration_date' => self::date(25), 'qty' => 40, 'unit' => 'tablet'],
                ['item' => self::PROPERTY_ITEM, 'batch_number' => self::batchNumber(3), 'expiration_date' => '—', 'qty' => 1, 'unit' => 'unit'],
            ],
            'units' => [
                [
                    'item' => self::PROPERTY_ITEM,
                    'brand' => 'Acme',
                    'model' => 'ProBook 14',
                    'serial_number' => 'SN-DEMO-0001',
                    'unit_cost' => '₱55,000.00',
                    ...self::badge('class', PropertyClass::Ppe),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function propertyDocuments(): array
    {
        return [
            'rows' => [
                [
                    'number' => self::parNumber(),
                    ...self::badge('class', PropertyClass::Ppe),
                    'document_date' => self::date(-1),
                    'accountable' => self::REQUESTER,
                    'source' => 'RIS '.self::risNumber(),
                    'lines' => 1,
                    'total' => '₱55,000.00',
                    ...self::badge('status', PropertyDocumentStatus::Draft),
                ],
            ],
            // The draft PAR the issuance above produced, as opened in the editor.
            // Quantity, unit and cost come from the issued unit; the property
            // number stays blank because users type it before finalizing.
            'editor' => [
                'fund_cluster' => '01',
                'document_date' => self::date(-1),
                'from_name' => self::STAFF,
                'from_position' => 'Supply Officer II',
                'to_name' => self::REQUESTER,
                'to_position' => self::OFFICE,
                'line' => [
                    'item_name' => self::PROPERTY_ITEM,
                    'item_type' => 'Notebook computer, 14-inch',
                    'brand' => 'Acme',
                    'model' => 'ProBook 14',
                    'serial_number' => 'SN-DEMO-0001',
                    'quantity' => 1,
                    'unit' => 'unit',
                    'unit_cost' => '55,000.00',
                    'line_total' => '₱55,000.00',
                    'property_number' => '',
                    'date_acquired' => self::date(-1),
                    ...self::badge('class', PropertyClass::Ppe),
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function propertyTags(): array
    {
        return [
            'rows' => [
                [
                    'property_number' => self::parNumber(),
                    'item' => 'Laptop, Acme ProBook 14 (SN-DEMO-0001)',
                    'accountable' => self::REQUESTER,
                    'document' => self::parNumber(),
                    ...self::badge('status', PropertyTagStatus::Pending),
                    'prints' => 0,
                    'last_printed' => '—',
                ],
            ],
        ];
    }

    /*
     * The six Monitoring steps show the end of the story: DR-0001 received 14
     * days ago (300 + 200 tablets, 2 laptops), 20 tablets damaged 10 days ago,
     * and the request issued yesterday (40 tablets, 1 laptop). So Paracetamol
     * holds 440 (240 in batch 1, 200 in batch 2) and the Laptop holds 1 unit.
     * Before that, DON-0001 donated 100 Amoxicillin capsules 20 days ago; the
     * batch expired 5 days ago untouched, so it is on hand but not usable.
     */

    /**
     * Stock Monitoring: status tiles, the item list (most urgent first) and the
     * Paracetamol row's drill-down.
     *
     * @return array{
     *     counts: array<string, int>,
     *     categories: list<string>,
     *     items: list<array{name: string, item_code: string, categories: string, status_label: string, status_color: string, available: int, unit: string, reorder_level: int, minimum_stock: int, expired: int, committed: int, free: int, daily_usage: ?string, cover_days: ?int, next_expiry: ?string, next_expiry_soon: bool}>,
     *     detail: array{item_code: string, trend: list<array{date: string, balance: int}>, reorder_level: int, minimum_stock: int, movement: array{received: int, issued: int, adjusted: int}, stock_value: string, last_received: string, method: string, committed: int, unit: string, batches: list<array{order: ?int, expired: bool, soon: bool, batch_number: string, lot_number: string, location: string, received_at: string, remaining: int, received: int, reserved: int, expiration_date: string}>}
     * }
     */
    public static function stockMonitoring(): array
    {
        // Same maths as StockFigures::decorate(): usage over the last USAGE_DAYS days.
        $usage = fn (int $issued): float => $issued / StockFigures::USAGE_DAYS;
        $cover = fn (int $free, int $issued): int => (int) floor($free / $usage($issued));
        $laptop = StockStatus::for(1, 1, 1);
        $medicine = StockStatus::for(440, 100, 200);
        $amoxicillin = StockStatus::for(0, 50, 100);

        $counts = array_fill_keys(array_column(StockStatus::cases(), 'value'), 0);
        $counts[$amoxicillin->value]++;
        $counts[$laptop->value]++;
        $counts[$medicine->value]++;

        // End-of-day on-hand balance for the last TREND_DAYS days.
        $trend = [];
        for ($day = 1 - StockFigures::TREND_DAYS; $day <= 0; $day++) {
            $trend[] = [
                'date' => self::date($day, 'Y-m-d'),
                'balance' => match (true) {
                    $day < -14 => 0,
                    $day < -10 => 500,
                    $day < -1 => 480,
                    default => 440,
                },
            ];
        }

        return [
            'counts' => $counts,
            'categories' => ['IT Equipment', self::CATEGORY],
            'items' => [
                [
                    'name' => self::EXPIRED_MEDICINE,
                    'item_code' => 'INV-0002',
                    'categories' => self::CATEGORY,
                    'status_label' => $amoxicillin->label(),
                    'status_color' => $amoxicillin->color(),
                    'available' => 0,
                    'unit' => 'capsule',
                    'reorder_level' => 100,
                    'minimum_stock' => 50,
                    'expired' => 100,
                    'committed' => 0,
                    'free' => 0,
                    // Never issued: the real page shows a dash and "No usage".
                    'daily_usage' => null,
                    'cover_days' => null,
                    'next_expiry' => null,
                    'next_expiry_soon' => false,
                ],
                [
                    'name' => self::PROPERTY_ITEM,
                    'item_code' => 'PRP-0001',
                    'categories' => 'IT Equipment',
                    'status_label' => $laptop->label(),
                    'status_color' => $laptop->color(),
                    'available' => 1,
                    'unit' => 'unit',
                    'reorder_level' => 1,
                    'minimum_stock' => 1,
                    'expired' => 0,
                    'committed' => 0,
                    'free' => 1,
                    'daily_usage' => number_format($usage(1), 1),
                    'cover_days' => $cover(1, 1),
                    'next_expiry' => null,
                    'next_expiry_soon' => false,
                ],
                [
                    'name' => self::MEDICINE,
                    'item_code' => 'INV-0001',
                    'categories' => self::CATEGORY,
                    'status_label' => $medicine->label(),
                    'status_color' => $medicine->color(),
                    'available' => 440,
                    'unit' => 'tablet',
                    'reorder_level' => 200,
                    'minimum_stock' => 100,
                    'expired' => 0,
                    'committed' => 0,
                    'free' => 440,
                    'daily_usage' => number_format($usage(40), 1),
                    'cover_days' => $cover(440, 40),
                    'next_expiry' => self::date(25, 'M d, Y'),
                    'next_expiry_soon' => true,
                ],
            ],
            'detail' => [
                'item_code' => 'INV-0001',
                'trend' => $trend,
                'reorder_level' => 200,
                'minimum_stock' => 100,
                'movement' => ['received' => 500, 'issued' => 40, 'adjusted' => -20],
                'stock_value' => '660.00',
                'last_received' => self::date(-14, 'M d, Y'),
                'method' => 'FEFO',
                'committed' => 0,
                'unit' => 'tablet',
                'batches' => [
                    ['order' => 1, 'expired' => false, 'soon' => true, 'batch_number' => self::batchNumber(1), 'lot_number' => self::lotNumber(1), 'location' => self::LOCATION, 'received_at' => self::date(-14, 'M d, Y'), 'remaining' => 240, 'received' => 300, 'reserved' => 0, 'expiration_date' => self::date(25, 'M d, Y')],
                    ['order' => 2, 'expired' => false, 'soon' => false, 'batch_number' => self::batchNumber(2), 'lot_number' => self::lotNumber(2), 'location' => self::LOCATION, 'received_at' => self::date(-14, 'M d, Y'), 'remaining' => 200, 'received' => 200, 'reserved' => 0, 'expiration_date' => self::date(400, 'M d, Y')],
                ],
            ],
        ];
    }

    /**
     * Expiration Monitoring: band tiles, value-at-risk timeline and the tracked
     * batches (dated, with stock left), soonest first. The expired Amoxicillin
     * batch can be ticked and written off; write_off is the modal as it opens
     * for that batch.
     *
     * @return array{
     *     summary: array<int|string, array{batches: int, units: int, value: string}>,
     *     timeline: list<array{month: string, expired: float, expiring: float}>,
     *     locations: list<string>,
     *     batches: list<array{item: string, item_code: string, batch_number: string, lot_number: string, location: string, remaining: int, unit: string, value: string, expires: string, badge_label: string, badge_color: string, expired: bool}>,
     *     write_off: array{reason: string, requested_by: string, approved_by: string, batches: int, units: int, value: string}
     * }
     */
    public static function expirationMonitoring(): array
    {
        $none = ['batches' => 0, 'units' => 0, 'value' => '0.00'];
        $batchOne = ['batches' => 1, 'units' => 240, 'value' => '360.00'];

        // Already expired, then each of the next six months (ExpirationMonitoring::timeline()).
        $expiresOn = CarbonImmutable::today()->addDays(25)->format('Y-m');
        $timeline = [['month' => 'Expired', 'expired' => 400.0, 'expiring' => 0.0]];
        for ($i = 0; $i < 6; $i++) {
            $month = CarbonImmutable::today()->startOfMonth()->addMonths($i);
            $timeline[] = ['month' => $month->format('M Y'), 'expired' => 0.0, 'expiring' => $month->format('Y-m') === $expiresOn ? 360.0 : 0.0];
        }

        return [
            'summary' => ['expired' => ['batches' => 1, 'units' => 100, 'value' => '400.00'], '7' => $none, '30' => $batchOne, '90' => $batchOne],
            'timeline' => $timeline,
            'locations' => [self::LOCATION],
            'batches' => [
                ['item' => self::EXPIRED_MEDICINE, 'item_code' => 'INV-0002', 'batch_number' => self::expiredBatchNumber(), 'lot_number' => self::expiredLotNumber(), 'location' => self::LOCATION, 'remaining' => 100, 'unit' => 'capsule', 'value' => '400.00', 'expires' => self::date(-5, 'M d, Y'), 'badge_label' => '5 days ago', 'badge_color' => 'red', 'expired' => true],
                ['item' => self::MEDICINE, 'item_code' => 'INV-0001', 'batch_number' => self::batchNumber(1), 'lot_number' => self::lotNumber(1), 'location' => self::LOCATION, 'remaining' => 240, 'unit' => 'tablet', 'value' => '360.00', 'expires' => self::date(25, 'M d, Y'), 'badge_label' => '25 days left', 'badge_color' => 'amber', 'expired' => false],
                ['item' => self::MEDICINE, 'item_code' => 'INV-0001', 'batch_number' => self::batchNumber(2), 'lot_number' => self::lotNumber(2), 'location' => self::LOCATION, 'remaining' => 200, 'unit' => 'tablet', 'value' => '300.00', 'expires' => self::date(400, 'M d, Y'), 'badge_label' => '400 days left', 'badge_color' => 'zinc', 'expired' => false],
            ],
            'write_off' => [
                'reason' => ExpirationMonitoring::DEFAULT_REASON,
                'requested_by' => self::STAFF,
                'approved_by' => '',
                'batches' => 1,
                'units' => 100,
                'value' => '400.00',
            ],
        ];
    }

    /**
     * Transaction History: the default "Last 30 days" view, newest first.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     totals: array{entries: int, in: int, out: int, net: int},
     *     users: list<string>,
     *     transactions: list<array{date: string, time: string, type_label: string, type_color: string, type_icon: string, item: string, item_code: string, batch_number: string, quantity: int, unit: string, balance_after: int, reference_label: string, reference_detail: string, user: string}>
     * }
     */
    public static function transactionHistory(): array
    {
        $receipt = [self::DR_NUMBER, self::SUPPLIER.' · PO PO-2026-0001'];
        $issuance = [self::issuanceNumber(), self::requestNumber().' · to '.self::REQUESTER];

        return [
            'period' => ['from' => self::date(-29), 'to' => self::date(0)],
            'totals' => ['entries' => 7, 'in' => 602, 'out' => 61, 'net' => 541],
            'users' => [self::STAFF],
            'transactions' => [
                self::transaction(-1, '11:00 AM', InventoryTransactionType::Issuance, self::PROPERTY_ITEM, 'PRP-0001', self::batchNumber(3), -1, 'unit', 1, $issuance),
                self::transaction(-1, '11:00 AM', InventoryTransactionType::Issuance, self::MEDICINE, 'INV-0001', self::batchNumber(1), -40, 'tablet', 440, $issuance),
                self::transaction(-10, '2:15 PM', InventoryTransactionType::Adjustment, self::MEDICINE, 'INV-0001', self::batchNumber(1), -20, 'tablet', 480, [AdjustmentType::Damage->label(), 'Blister packs crushed in transit']),
                self::transaction(-14, '9:30 AM', InventoryTransactionType::Receipt, self::PROPERTY_ITEM, 'PRP-0001', self::batchNumber(3), 2, 'unit', 2, $receipt),
                self::transaction(-14, '9:30 AM', InventoryTransactionType::Receipt, self::MEDICINE, 'INV-0001', self::batchNumber(2), 200, 'tablet', 500, $receipt),
                self::transaction(-14, '9:30 AM', InventoryTransactionType::Receipt, self::MEDICINE, 'INV-0001', self::batchNumber(1), 300, 'tablet', 300, $receipt),
                self::transaction(-20, '8:45 AM', InventoryTransactionType::Receipt, self::EXPIRED_MEDICINE, 'INV-0002', self::expiredBatchNumber(), 100, 'capsule', 100, [self::DONATION_NUMBER, 'Donation · '.self::SUPPLIER]),
            ],
        ];
    }

    /**
     * Stock Reconciliation: the default "Last 30 days" view, items by name.
     * Every item balances and there are no ledger exceptions. The service only
     * flags figures that don't add up (balance breaks, batch, receipt and
     * issuance mismatches, negative stock), never expiry, and its Actual counts
     * expired batches too, so the Amoxicillin row balances.
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     totals: array{items: int, balanced: int, short: int, overflow: int, unverified: int, variance_units: int},
     *     categories: list<string>,
     *     locations: list<string>,
     *     rows: list<array{name: string, unit: string, opening: int, received: int, issued: int, adjusted: int, expected: int, actual: ?int, variance: ?int, status: string, status_label: string, status_color: string, exception_count: int, exception_kinds: array<string, int>}>,
     *     exceptions: list<array{kind: string, item_name: string, batch_number: ?string, occurred_at: string, expected: ?int, actual: ?int, difference: ?int, message: string}>
     * }
     */
    public static function stockReconciliation(): array
    {
        $row = fn (string $name, string $unit, int $received, int $issued, int $adjusted): array => [
            'name' => $name,
            'unit' => $unit,
            'opening' => 0,
            'received' => $received,
            'issued' => $issued,
            'adjusted' => $adjusted,
            'expected' => $received - $issued + $adjusted,
            'actual' => $received - $issued + $adjusted,
            'variance' => 0,
            'status' => 'balanced',
            'status_label' => 'Balanced',
            'status_color' => 'green',
            'exception_count' => 0,
            'exception_kinds' => [],
        ];

        return [
            'period' => ['from' => self::date(-29), 'to' => self::date(0)],
            'totals' => ['items' => 3, 'balanced' => 3, 'short' => 0, 'overflow' => 0, 'unverified' => 0, 'variance_units' => 0],
            'categories' => ['IT Equipment', self::CATEGORY],
            'locations' => [self::LOCATION],
            'rows' => [
                $row(self::EXPIRED_MEDICINE, 'capsule', 100, 0, 0),
                $row(self::PROPERTY_ITEM, 'unit', 2, 1, 0),
                $row(self::MEDICINE, 'tablet', 500, 40, -20),
            ],
            'exceptions' => [],
        ];
    }

    /**
     * Reports: the default "Last 90 days" view, bucketed by week. Nothing
     * moved in the previous 90 days, so the deltas have no baseline (null).
     *
     * @return array{
     *     period: array{from: string, to: string},
     *     bucket: string,
     *     summary: array{stock_value: float, stock_units: int, expired_value: float, received: int, received_delta: ?float, issued: int, issued_delta: ?float, adjusted: int, adjusted_previous: int, needs_reorder: int, out_of_stock: int, expiring_soon: int},
     *     health: array{out: int, critical: int, reorder: int, healthy: int},
     *     movement: list<array{date: string, received: int, issued: int, written_down: int}>,
     *     by_supplier: list<array{supplier: string, value: float, units: int, donated_value: float, purchased_value: float, deliveries: int}>,
     *     by_location: list<array{location: string, value: float, units: int}>,
     *     top_issued: list<array{item: string, units: int}>,
     *     adjustments: list<array{label: string, count: int, units: int, color: string}>,
     *     requisitions: list<array{label: string, count: int, color: string}>,
     *     reorder: list<array{name: string, item_code: string, health: string, status_label: string, status_color: string, available: int, unit: string, minimum_stock: int, reorder_level: int, shortfall: int, last_received: string}>
     * }
     */
    public static function reports(): array
    {
        $today = CarbonImmutable::today();
        $start = $today->subDays(89);

        // Weekly buckets from the start's week, empty weeks kept (Reports::movement()).
        $weekOf = fn (int $days): string => $today->addDays($days)->startOfWeek()->toDateString();
        $movement = [];
        for ($week = $start->startOfWeek(); $week->lte($today); $week = $week->addWeek()) {
            $date = $week->toDateString();
            $movement[] = [
                'date' => $date,
                'received' => ($date === $weekOf(-20) ? 100 : 0) + ($date === $weekOf(-14) ? 502 : 0),
                'issued' => $date === $weekOf(-1) ? 41 : 0,
                'written_down' => $date === $weekOf(-10) ? 20 : 0,
            ];
        }

        $laptop = StockStatus::for(1, 1, 1);
        $amoxicillin = StockStatus::for(0, 50, 100);

        return [
            'period' => ['from' => $start->format('M j, Y'), 'to' => $today->format('M j, Y')],
            'bucket' => 'week',
            'summary' => [
                'stock_value' => 55660.0,
                'stock_units' => 441,
                'expired_value' => 400.0,
                'received' => 602,
                'received_delta' => null,
                'issued' => 41,
                'issued_delta' => null,
                'adjusted' => -20,
                'adjusted_previous' => 0,
                'needs_reorder' => 2,
                'out_of_stock' => 1,
                'expiring_soon' => 1,
            ],
            'health' => ['out' => 1, 'critical' => 1, 'reorder' => 0, 'healthy' => 1],
            'movement' => $movement,
            'by_supplier' => [
                ['supplier' => self::SUPPLIER, 'value' => 111150.0, 'units' => 602, 'donated_value' => 400.0, 'purchased_value' => 110750.0, 'deliveries' => 2],
            ],
            'by_location' => [
                ['location' => self::LOCATION, 'value' => 55660.0, 'units' => 441],
            ],
            'top_issued' => [
                ['item' => self::MEDICINE, 'units' => 40],
                ['item' => self::PROPERTY_ITEM, 'units' => 1],
            ],
            'adjustments' => [
                ['label' => AdjustmentType::Damage->label(), 'count' => 1, 'units' => -20, 'color' => AdjustmentType::Damage->color()],
            ],
            'requisitions' => [
                ['label' => RequisitionStatus::Issued->label(), 'count' => 1, 'color' => RequisitionStatus::Issued->color()],
            ],
            'reorder' => [
                [
                    'name' => self::EXPIRED_MEDICINE,
                    'item_code' => 'INV-0002',
                    'health' => $amoxicillin->value,
                    'status_label' => $amoxicillin->label(),
                    'status_color' => $amoxicillin->color(),
                    'available' => 0,
                    'unit' => 'capsule',
                    'minimum_stock' => 50,
                    'reorder_level' => 100,
                    'shortfall' => 100,
                    'last_received' => self::date(-20, 'M d, Y'),
                ],
                [
                    'name' => self::PROPERTY_ITEM,
                    'item_code' => 'PRP-0001',
                    'health' => $laptop->value,
                    'status_label' => $laptop->label(),
                    'status_color' => $laptop->color(),
                    'available' => 1,
                    'unit' => 'unit',
                    'minimum_stock' => 1,
                    'reorder_level' => 1,
                    'shortfall' => 0,
                    'last_received' => self::date(-14, 'M d, Y'),
                ],
            ],
        ];
    }

    /**
     * Audit Logs: the RIS header recorded on approval, then the PAR drafted by
     * the issuance, finalized today and then corrected with a reason, newest
     * first.
     *
     * @return array{
     *     action_options: list<string>,
     *     type_options: list<string>,
     *     users: list<string>,
     *     logs: list<array{date: string, time: string, user: string, action_label: string, action_color: string, record: string, reason: ?string, changes: array<string, array{0: ?string, 1: ?string}>}>
     * }
     */
    public static function auditLogs(): array
    {
        $par = 'PAR '.self::parNumber();

        return [
            'action_options' => array_map(fn (AuditAction $action): string => $action->label(), AuditAction::cases()),
            'type_options' => ['ICS', 'PAR', 'RIS'],
            'users' => [self::STAFF],
            'logs' => [
                // A finalized document is locked: editing it needs a change reason.
                [
                    'date' => self::date(0, 'M d, Y'),
                    'time' => '10:45 AM',
                    'user' => self::STAFF,
                    'action_label' => AuditAction::Updated->label(),
                    'action_color' => AuditAction::Updated->color(),
                    'record' => $par,
                    'reason' => 'Recipient position spelled out in full to match the office directory.',
                    'changes' => [
                        'to_position' => ['OPD', self::OFFICE],
                    ],
                ],
                [
                    'date' => self::date(0, 'M d, Y'),
                    'time' => '10:20 AM',
                    'user' => self::STAFF,
                    'action_label' => AuditAction::Finalized->label(),
                    'action_color' => AuditAction::Finalized->color(),
                    'record' => $par,
                    'reason' => null,
                    'changes' => [
                        'document_number' => [null, self::parNumber()],
                        'status' => [PropertyDocumentStatus::Draft->value, PropertyDocumentStatus::Active->value],
                        'finalized_at' => [null, self::date(0, 'Y-m-d').' 10:20:00'],
                    ],
                ],
                [
                    'date' => self::date(-1, 'M d, Y'),
                    'time' => '11:00 AM',
                    'user' => self::STAFF,
                    'action_label' => AuditAction::Created->label(),
                    'action_color' => AuditAction::Created->color(),
                    'record' => $par,
                    'reason' => null,
                    'changes' => [
                        'type' => [null, 'par'],
                        'status' => [null, PropertyDocumentStatus::Draft->value],
                        'to_name' => [null, self::REQUESTER],
                    ],
                ],
                [
                    'date' => self::date(-2, 'M d, Y'),
                    'time' => '3:40 PM',
                    'user' => self::STAFF,
                    'action_label' => AuditAction::Updated->label(),
                    'action_color' => AuditAction::Updated->color(),
                    'record' => 'RIS '.self::risNumber(),
                    'reason' => null,
                    'changes' => [
                        'ris_number' => [null, self::risNumber()],
                        'fund_cluster' => [null, '01'],
                        'status' => [RequisitionStatus::Pending->value, RequisitionStatus::Approved->value],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function users(): array
    {
        return [
            'rows' => [
                ['name' => 'Demo Admin', 'email' => 'admin@example.test', 'is_admin' => true, 'status_label' => 'Active', 'status_color' => 'green', 'last_login' => self::date(0), 'created' => self::date(-30)],
                ['name' => self::STAFF, 'email' => 'staff@example.test', 'is_admin' => false, 'status_label' => 'Active', 'status_color' => 'green', 'last_login' => self::date(-1), 'created' => self::date(-20)],
            ],
        ];
    }

    /**
     * One Transaction History row.
     *
     * @param  array{0: string, 1: string}  $reference  label and detail, as TransactionReferences resolves them
     * @return array{date: string, time: string, type_label: string, type_color: string, type_icon: string, item: string, item_code: string, batch_number: string, quantity: int, unit: string, balance_after: int, reference_label: string, reference_detail: string, user: string}
     */
    private static function transaction(int $days, string $time, InventoryTransactionType $type, string $item, string $itemCode, string $batchNumber, int $quantity, string $unit, int $balanceAfter, array $reference): array
    {
        return [
            'date' => self::date($days, 'M d, Y'),
            'time' => $time,
            'type_label' => $type->label(),
            'type_color' => $type->color(),
            'type_icon' => $type->icon(),
            'item' => $item,
            'item_code' => $itemCode,
            'batch_number' => $batchNumber,
            'quantity' => $quantity,
            'unit' => $unit,
            'balance_after' => $balanceAfter,
            'reference_label' => $reference[0],
            'reference_detail' => $reference[1],
            'user' => self::STAFF,
        ];
    }

    /**
     * A badge as `{prefix}_label` / `{prefix}_color` keys.
     *
     * @return array<string, string>
     */
    private static function badge(
        string $prefix,
        AdjustmentType|AuditAction|InventoryTransactionType|PropertyClass|PropertyDocumentStatus|PropertyTagStatus|ReceiptStatus|RequisitionStatus|StockStatus $case,
    ): array {
        return [$prefix.'_label' => $case->label(), $prefix.'_color' => $case->color()];
    }

    /*
     * Document numbers copy the real formats (config/inventory.php numbering and
     * the PropertySettings pattern defaults) as fixed strings built from the
     * story's dates. BatchCodeGenerator is never called, so no sequence is read
     * or claimed.
     */

    /** Batch number of a DR-0001 line: BAT-{Ymd}-{seq:5}. */
    private static function batchNumber(int $sequence): string
    {
        return 'BAT-'.self::date(-14, 'Ymd').'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }

    /** Lot number of a DR-0001 line: LOT-{Ymd}-{seq:5}. */
    private static function lotNumber(int $sequence): string
    {
        return 'LOT-'.self::date(-14, 'Ymd').'-'.str_pad((string) $sequence, 5, '0', STR_PAD_LEFT);
    }

    /** Batch number of the DON-0001 Amoxicillin line, received 20 days ago. */
    private static function expiredBatchNumber(): string
    {
        return 'BAT-'.self::date(-20, 'Ymd').'-00001';
    }

    /** Lot number of the DON-0001 Amoxicillin line. */
    private static function expiredLotNumber(): string
    {
        return 'LOT-'.self::date(-20, 'Ymd').'-00001';
    }

    /** The demo request, submitted three days ago: REQ-{Ym}-{seq:4}. */
    private static function requestNumber(): string
    {
        return 'REQ-'.self::date(-3, 'Ym').'-0001';
    }

    /** The issuance that releases the demo request: ISS-{Ym}-{seq:4}. */
    private static function issuanceNumber(): string
    {
        return 'ISS-'.self::date(-1, 'Ym').'-0001';
    }

    /** The RIS number recorded on approval: eight digits, the default RIS pattern. */
    private static function risNumber(): string
    {
        return self::date(-2, 'Ym').'01';
    }

    /** The PAR number: YYYY-MM-NNN, the default PAR pattern. The "PAR" prefix is shown by the form only. */
    private static function parNumber(): string
    {
        return self::date(-1, 'Y-m').'-001';
    }

    /**
     * A date relative to today, formatted for display (e.g. "Dec 1, 2026").
     */
    private static function date(int $days, string $format = 'M j, Y'): string
    {
        return CarbonImmutable::today()->addDays($days)->format($format);
    }
}
