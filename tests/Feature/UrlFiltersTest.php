<?php

use App\Livewire\Inventory\Adjustments;
use App\Livewire\Inventory\Categories;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Monitoring\AuditLogs;
use App\Livewire\PropertyManagement\PropertyTagQueue;
use App\Livewire\Requisitions\Approvals;
use App\Livewire\Requisitions\Issuances;
use App\Livewire\Requisitions\Requests;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();
});

test('list filters are restored from the page address', function (string $component, array $query, array $properties) {
    $page = Livewire::withoutLazyLoading()->withQueryParams($query)->test($component);

    foreach ($properties as $property => $value) {
        $page->assertSet($property, $value);
    }
})->with([
    'requests' => [Requests::class, ['q' => 'ward', 'status' => 'approved'], ['search' => 'ward', 'status' => 'approved']],
    'approvals' => [Approvals::class, ['q' => 'ward', 'status' => 'rejected'], ['search' => 'ward', 'status' => 'rejected']],
    'issuances' => [Issuances::class, ['q' => 'ward', 'status' => 'issued'], ['search' => 'ward', 'status' => 'issued']],
    'receiving' => [Receiving::class, ['q' => 'DR-1', 'type' => 'donation'], ['search' => 'DR-1', 'type' => 'donation']],
    'adjustments' => [Adjustments::class, ['q' => 'BAT', 'type' => 'damage'], ['search' => 'BAT', 'type' => 'damage']],
    'items' => [Items::class, ['q' => 'pen', 'status' => 'inactive'], ['search' => 'pen', 'status' => 'inactive']],
    'categories' => [Categories::class, ['q' => 'office'], ['search' => 'office']],
    'audit logs' => [AuditLogs::class, ['q' => 'RIS', 'type' => 'requisition'], ['search' => 'RIS', 'auditableType' => 'requisition']],
    'tag queue' => [PropertyTagQueue::class, ['q' => 'LV', 'type' => 'par'], ['search' => 'LV', 'documentType' => 'par']],
]);

test('a junk filter in the page address falls back to the default', function (string $component, string $property, string $default) {
    Livewire::withoutLazyLoading()
        ->withQueryParams([$property => 'bogus'])
        ->test($component)
        ->assertSet($property, $default);
})->with([
    'requests' => [Requests::class, 'status', ''],
    'approvals' => [Approvals::class, 'status', 'pending'],
    'issuances' => [Issuances::class, 'status', 'releasable'],
    'receiving' => [Receiving::class, 'type', ''],
    'adjustments' => [Adjustments::class, 'type', ''],
    'items' => [Items::class, 'status', ''],
]);
