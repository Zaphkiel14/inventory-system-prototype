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

    public const DR_NUMBER = 'DR-0001';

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
            OnboardingStep::Monitoring => self::monitoring(),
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
                    'deliveries' => 1,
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
                ['name' => self::LOCATION, 'type' => StorageLocationForm::TYPES[3], 'batches' => 3],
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
                    'unit' => 'tablet',
                    'requires_expiry' => true,
                    'is_property' => false,
                    'minimum_stock' => 100,
                    'reorder_level' => 200,
                    'is_active' => true,
                ],
                [
                    'item_code' => 'PRP-0001',
                    'name' => self::PROPERTY_ITEM,
                    'unit' => 'unit',
                    'requires_expiry' => false,
                    'is_property' => true,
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

    /**
     * @return array<string, mixed>
     */
    public static function monitoring(): array
    {
        return [
            'tiles' => [
                ['label' => StockStatus::Out->label(), 'count' => 0, 'color' => StockStatus::Out->color()],
                ['label' => StockStatus::Critical->label(), 'count' => 0, 'color' => StockStatus::Critical->color()],
                ['label' => StockStatus::Reorder->label(), 'count' => 1, 'color' => StockStatus::Reorder->color()],
                ['label' => StockStatus::Healthy->label(), 'count' => 1, 'color' => StockStatus::Healthy->color()],
            ],
            'stock' => [
                [
                    'item' => self::MEDICINE,
                    'unit' => 'tablet',
                    ...self::badge('status', StockStatus::Healthy),
                    'usable' => 440,
                    'committed' => 0,
                    'free' => 440,
                    'usage_per_day' => '1.3',
                    'days_of_cover' => '338',
                    'next_expiry' => self::date(25),
                ],
                [
                    'item' => self::PROPERTY_ITEM,
                    'unit' => 'unit',
                    ...self::badge('status', StockStatus::Reorder),
                    'usable' => 1,
                    'committed' => 0,
                    'free' => 1,
                    'usage_per_day' => '0.0',
                    'days_of_cover' => '—',
                    'next_expiry' => '—',
                ],
            ],
            'expiring' => [
                ['item' => self::MEDICINE, 'batch_number' => self::batchNumber(1), 'expiration_date' => self::date(25), 'days_left' => 25, 'qty' => 240],
            ],
            'ledger' => [
                self::ledgerRow(-14, InventoryTransactionType::Receipt, self::MEDICINE, '+300', 300, self::DR_NUMBER),
                self::ledgerRow(-14, InventoryTransactionType::Receipt, self::MEDICINE, '+200', 500, self::DR_NUMBER),
                self::ledgerRow(-14, InventoryTransactionType::Receipt, self::PROPERTY_ITEM, '+2', 2, self::DR_NUMBER),
                self::ledgerRow(-10, InventoryTransactionType::Adjustment, self::MEDICINE, '-20', 480, AdjustmentType::Damage->label()),
                self::ledgerRow(-1, InventoryTransactionType::Issuance, self::MEDICINE, '-40', 440, self::issuanceNumber()),
                self::ledgerRow(-1, InventoryTransactionType::Issuance, self::PROPERTY_ITEM, '-1', 1, self::issuanceNumber()),
            ],
            'audit' => [
                ['date' => self::date(-2), 'user' => self::APPROVER, 'event' => AuditAction::Created->label(), 'subject' => 'RIS '.self::risNumber()],
                ['date' => self::date(0), 'user' => self::STAFF, 'event' => AuditAction::Finalized->label(), 'subject' => self::parNumber()],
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
     * @return array{date: string, type_label: string, type_color: string, item: string, quantity: string, balance_after: int, reference: string}
     */
    private static function ledgerRow(int $days, InventoryTransactionType $type, string $item, string $quantity, int $balanceAfter, string $reference): array
    {
        return [
            'date' => self::date($days),
            'type_label' => $type->label(),
            'type_color' => $type->color(),
            'item' => $item,
            'quantity' => $quantity,
            'balance_after' => $balanceAfter,
            'reference' => $reference,
        ];
    }

    /**
     * A badge as `{prefix}_label` / `{prefix}_color` keys.
     *
     * @return array<string, string>
     */
    private static function badge(
        string $prefix,
        AdjustmentType|PropertyClass|PropertyDocumentStatus|PropertyTagStatus|ReceiptStatus|RequisitionStatus|StockStatus $case,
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
