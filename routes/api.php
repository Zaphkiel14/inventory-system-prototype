<?php

use App\Enums\ReportSection;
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
