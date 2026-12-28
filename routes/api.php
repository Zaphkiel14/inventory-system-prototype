<?php

use App\Enums\ReportSection;
use App\Http\Controllers\Api\V1\IctItemController;
use App\Http\Controllers\Api\V1\IctPropertyController;
use App\Http\Controllers\Api\V1\PropertyRegistrationRequestController;
use App\Http\Controllers\Api\V1\ReportController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

// Public and read-only by design: no auth, throttled per IP.
Route::prefix('v1')->name('api.v1.')->middleware('throttle:reports-api')->group(function (): void {
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    // Constrained, so an unknown section is a plain 404 instead of the enum
    // binding error, whose message names the class.
    Route::get('/reports/{section}', [ReportController::class, 'show'])
        ->whereIn('section', array_column(ReportSection::cases(), 'value'))
        ->name('reports.show');
});

// PMSS integration: Sanctum tokens with abilities, throttled per token.
Route::prefix('v1')->name('api.v1.')
    ->middleware(['auth:sanctum', 'api.active', 'throttle:integration-api'])
    ->group(function (): void {
        Route::middleware('ability:ict-properties:read')->group(function (): void {
            Route::get('/ict-items', [IctItemController::class, 'index'])->name('ict-items.index');
            Route::get('/ict-properties', [IctPropertyController::class, 'index'])->name('ict-properties.index');
        });

        Route::middleware('ability:registration-requests:create')->group(function (): void {
            Route::post('/property-registration-requests', [PropertyRegistrationRequestController::class, 'store'])
                ->name('registration-requests.store');
            Route::get('/property-registration-requests/{id}', [PropertyRegistrationRequestController::class, 'show'])
                ->whereNumber('id')
                ->name('registration-requests.show');
        });
    });
