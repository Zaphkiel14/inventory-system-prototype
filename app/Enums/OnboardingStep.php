<?php

namespace App\Enums;

use App\Models\User;

/**
 * The onboarding tour steps. Case order is the tour order: the order a new
 * team would use each module on an empty system.
 */
enum OnboardingStep: string
{
    case Categories = 'categories';
    case Suppliers = 'suppliers';
    case StorageLocations = 'storage-locations';
    case Items = 'items';
    case Receiving = 'receiving';
    case Stocks = 'stocks';
    case Adjustments = 'adjustments';
    case Requests = 'requests';
    case Approvals = 'approvals';
    case Issuances = 'issuances';
    case PropertyDocuments = 'property-documents';
    case PropertyTags = 'property-tags';
    case StockMonitoring = 'stock-monitoring';
    case ExpirationMonitoring = 'expiration-monitoring';
    case TransactionHistory = 'transaction-history';
    case StockReconciliation = 'stock-reconciliation';
    case Reports = 'reports';
    case AuditLogs = 'audit-logs';
    case Users = 'users';

    public function label(): string
    {
        return match ($this) {
            self::Categories => 'Categories',
            self::Suppliers => 'Suppliers',
            self::StorageLocations => 'Storage Locations',
            self::Items => 'Items',
            self::Receiving => 'Receiving',
            self::Stocks => 'Inventory Stock',
            self::Adjustments => 'Adjustments',
            self::Requests => 'Requests',
            self::Approvals => 'Approvals',
            self::Issuances => 'Issuances',
            self::PropertyDocuments => 'ICS & PAR',
            self::PropertyTags => 'Property Tags',
            self::StockMonitoring => 'Stock Monitoring',
            self::ExpirationMonitoring => 'Expiration Monitoring',
            self::TransactionHistory => 'Transaction History',
            self::StockReconciliation => 'Stock Reconciliation',
            self::Reports => 'Reports',
            self::AuditLogs => 'Audit Logs',
            self::Users => 'Users',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Categories => 'Group items so lists, reports and filters stay organised.',
            self::Suppliers => 'Record who delivers or donates stock. Suppliers with deliveries can only be deactivated.',
            self::StorageLocations => 'Set up where stock is kept, such as the Main Pharmacy.',
            self::Items => 'Define each item, its unit, reorder levels, and whether it tracks expiry or is property.',
            self::Receiving => 'Record a delivery. Each line creates a batch with its own lot and expiry.',
            self::Stocks => 'See available and committed quantities per item, and which batch goes out first (FEFO).',
            self::Adjustments => 'Correct a batch for damage, loss, expiry or a recount. Adjustments are append-only.',
            self::Requests => 'Offices request supplies through the public portal, and requests land here.',
            self::Approvals => 'Approve a request and record its RIS header. Approval commits quantities but moves no stock.',
            self::Issuances => 'Release approved quantities. Batches are picked FEFO, and property items get serials.',
            self::PropertyDocuments => 'Issued property becomes ICS or PAR drafts. Finalize them to lock them.',
            self::PropertyTags => 'Preview property tag stickers, print them, and confirm each print.',
            self::StockMonitoring => 'See usable, committed and free stock per item against its thresholds, and how many days it will last.',
            self::ExpirationMonitoring => 'Track batches nearing expiry, see the value at risk, and write off what has expired.',
            self::TransactionHistory => 'Search the ledger: every receipt, issuance and adjustment with its balance and source document.',
            self::StockReconciliation => 'Check that opening plus received, minus issued, plus or minus adjusted equals the stock on hand.',
            self::Reports => 'Review stock value, movement, stock health and activity for a period.',
            self::AuditLogs => 'See who changed ICS, PAR and RIS records, when and why, with the old and new values.',
            self::Users => 'Add staff accounts and manage who can sign in. Admins only.',
        };
    }

    /**
     * A Flux (Heroicons) icon name for the step.
     */
    public function icon(): string
    {
        return match ($this) {
            self::Categories => 'tag',
            self::Suppliers => 'truck',
            self::StorageLocations => 'building-storefront',
            self::Items => 'cube',
            self::Receiving => 'inbox-arrow-down',
            self::Stocks => 'archive-box',
            self::Adjustments => 'adjustments-horizontal',
            self::Requests => 'document-plus',
            self::Approvals => 'check-badge',
            self::Issuances => 'arrow-up-on-square-stack',
            self::PropertyDocuments => 'document-text',
            self::PropertyTags => 'qr-code',
            self::StockMonitoring => 'chart-bar',
            self::ExpirationMonitoring => 'clock',
            self::TransactionHistory => 'arrows-right-left',
            self::StockReconciliation => 'clipboard-document-check',
            self::Reports => 'presentation-chart-line',
            self::AuditLogs => 'clipboard-document-list',
            self::Users => 'users',
        };
    }

    /**
     * The name of the real (live) route this step demonstrates.
     */
    public function realRoute(): string
    {
        return match ($this) {
            self::Categories => 'inventory.categories',
            self::Suppliers => 'inventory.suppliers',
            self::StorageLocations => 'configurations.storage-locations',
            self::Items => 'inventory.items',
            self::Receiving => 'inventory.receiving',
            self::Stocks => 'inventory.stocks',
            self::Adjustments => 'inventory.adjustments',
            self::Requests => 'requisitions.requests',
            self::Approvals => 'requisitions.approvals',
            self::Issuances => 'requisitions.issuances',
            self::PropertyDocuments => 'property-management.par',
            self::PropertyTags => 'property-management.tags',
            self::StockMonitoring => 'monitoring.stock-monitoring',
            self::ExpirationMonitoring => 'monitoring.expiration-monitoring',
            self::TransactionHistory => 'monitoring.transaction-history',
            self::StockReconciliation => 'monitoring.stock-reconciliation',
            self::Reports => 'monitoring.reports',
            self::AuditLogs => 'monitoring.audit-logs',
            self::Users => 'users.index',
        };
    }

    /**
     * Whether the user may take this step. Only active admins can manage users.
     */
    public function isVisibleTo(User $user): bool
    {
        return $this !== self::Users || $user->isAdmin();
    }

    /**
     * The steps this user takes, in tour order.
     *
     * @return list<self>
     */
    public static function visibleTo(User $user): array
    {
        return array_values(array_filter(self::cases(), fn (self $step): bool => $step->isVisibleTo($user)));
    }
}
