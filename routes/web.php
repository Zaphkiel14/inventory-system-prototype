<?php

use App\Http\Controllers\ManualImageController;
use App\Http\Controllers\Property\PropertyDocumentBatchPdfController;
use App\Http\Controllers\Property\PropertyDocumentPdfController;
use App\Http\Controllers\Property\PropertyTagPdfController;
use App\Http\Controllers\Property\RisBatchPdfController;
use App\Http\Controllers\Property\RisPdfController;
use App\Http\Controllers\Reports\ReportExportController;
use App\Livewire\Configurations\PropertySettings;
use App\Livewire\Configurations\StickerProfiles;
use App\Livewire\Configurations\StorageLocations;
use App\Livewire\Dashboard;
use App\Livewire\Inventory\Adjustments;
use App\Livewire\Inventory\Categories;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Inventory\Stocks;
use App\Livewire\Inventory\Suppliers;
use App\Livewire\Manual\UserManual;
use App\Livewire\Monitoring\AuditLogs;
use App\Livewire\Monitoring\ExpirationMonitoring;
use App\Livewire\Monitoring\Reports;
use App\Livewire\Monitoring\StockMonitoring;
use App\Livewire\Monitoring\StockReconciliation;
use App\Livewire\Monitoring\TransactionHistory;
use App\Livewire\Onboarding\Tour;
use App\Livewire\PropertyManagement\InventoryCustodianSlips;
use App\Livewire\PropertyManagement\PropertyAcknowledgmentReceipts;
use App\Livewire\PropertyManagement\PropertyRegister;
use App\Livewire\PropertyManagement\PropertyTagQueue;
use App\Livewire\PropertyManagement\RegistrationRequests;
use App\Livewire\PublicPortal;
use App\Livewire\Requisitions\RequisitionList;
use App\Livewire\Users\UserList;
use Illuminate\Support\Facades\Route;

// Public welcome page: submit a supply request or track one (no account needed).
Route::livewire('/', PublicPortal::class)->name('home');

Route::middleware(['auth', 'auth.session'])->group(function () {
    Route::get('dashboard', Dashboard::class)->name('dashboard');

    // Onboarding tour: read-only demo replicas of each module, fed by DemoScenario.
    Route::get('onboarding/tour/{step}', Tour::class)->name('onboarding.tour');

    // User Manual: how-to guides, open to every signed-in user.
    Route::prefix('manual')
        ->name('manual.')
        ->group(function () {
            Route::get('/', UserManual::class)->name('index');
            Route::get('images/{image}', ManualImageController::class)->where('image', '[A-Za-z0-9_.-]+')->name('image');
            Route::get('{guide}', UserManual::class)->where('guide', '[a-z0-9-]+')->name('show');
        });

    // Chart demo page, local development only.
    if (app()->environment('local')) {
        Route::view('charts', 'charts')->name('charts');
    }

    // Configurations
    Route::prefix('configurations')
        ->name('configurations.')
        ->group(function () {
            Route::get('storage-locations', StorageLocations::class)->name('storage-locations');
            Route::get('property-settings', PropertySettings::class)->name('property-settings');
            Route::get('sticker-profiles', StickerProfiles::class)->name('sticker-profiles');
        });

    // Inventory
    Route::prefix('inventory')
        ->name('inventory.')
        ->group(function () {
            Route::get('stocks', Stocks::class)->name('stocks');
            Route::get('receiving', Receiving::class)->name('receiving');
            Route::get('adjustments', Adjustments::class)->name('adjustments');
            Route::get('items', Items::class)->name('items');
            Route::get('categories', Categories::class)->name('categories');
            Route::get('suppliers', Suppliers::class)->name('suppliers');
        });
    Route::prefix('requisitions')
        ->name('requisitions.')
        ->group(function () {
            Route::get('/', RequisitionList::class)->name('index');

            Route::get('ris-batch', RisBatchPdfController::class)->name('ris-batch');
            Route::get('{requisition}/ris', RisPdfController::class)->name('ris');
        });

    Route::prefix('monitoring')
        ->name('monitoring.')
        ->group(function () {
            Route::get('reports', Reports::class)->name('reports');
            Route::get('reports/export/{format}', ReportExportController::class)->whereIn('format', ['pdf', 'xlsx'])->name('reports.export');
            Route::get('stock-monitoring', StockMonitoring::class)->name('stock-monitoring');
            Route::get('expiration-monitoring', ExpirationMonitoring::class)->name('expiration-monitoring');
            Route::get('transaction-history', TransactionHistory::class)->name('transaction-history');
            Route::get('stock-reconciliation', StockReconciliation::class)->name('stock-reconciliation');
            Route::get('audit-logs', AuditLogs::class)->name('audit-logs');
        });

    Route::prefix('property-management')
        ->name('property-management.')
        ->group(function () {
            Route::get('ics', InventoryCustodianSlips::class)->name('ics');
            Route::get('par', PropertyAcknowledgmentReceipts::class)->name('par');
            Route::get('register', PropertyRegister::class)->name('register');
            Route::get('registration-requests', RegistrationRequests::class)
                ->middleware('can:view-registration-requests')
                ->name('registration-requests');
            Route::get('documents/batch-pdf', PropertyDocumentBatchPdfController::class)->name('documents.batch-pdf');
            Route::get('documents/{document}/pdf', PropertyDocumentPdfController::class)->name('documents.pdf');
            Route::get('tags', PropertyTagQueue::class)->name('tags');

            // Sticker previews: signed, short-lived links handed out by the tag
            // queue. They only render a PDF; prints are logged by the queue.
            Route::middleware('signed')->group(function () {
                Route::get('tags/sheet', PropertyTagPdfController::class)->name('tags.sheet');
                Route::get('tags/blank', PropertyTagPdfController::class)->name('tags.blank');
                Route::get('tags/calibration', PropertyTagPdfController::class)->name('tags.calibration');
            });
        });

    // User management: active admins only. Every other staff page stays open.
    Route::prefix('users')
        ->name('users.')
        ->middleware(['can:manage-users', 'password.confirm'])
        ->group(function () {
            Route::get('/', UserList::class)->name('index');
        });
});

require __DIR__.'/settings.php';
