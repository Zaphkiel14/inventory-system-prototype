<?php

use App\Livewire\Inventory\Adjustments;
use App\Livewire\Inventory\Categories;
use App\Livewire\Inventory\Items;
use App\Livewire\Inventory\Receiving;
use App\Livewire\Monitoring\AuditLogs;
use App\Livewire\PropertyManagement\PropertyTagQueue;
use App\Livewire\Requisitions\RequisitionList;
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
    'requisitions, approved' => [RequisitionList::class, ['q' => 'ward', 'status' => 'approved'], ['search' => 'ward', 'status' => 'approved']],
    'requisitions, rejected' => [RequisitionList::class, ['q' => 'ward', 'status' => 'rejected'], ['search' => 'ward', 'status' => 'rejected']],
    'requisitions, to release' => [RequisitionList::class, ['q' => 'ward', 'status' => 'release'], ['search' => 'ward', 'status' => 'release']],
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
    'requisitions' => [RequisitionList::class, 'status', 'action'],
    'receiving' => [Receiving::class, 'type', ''],
    'adjustments' => [Adjustments::class, 'type', ''],
    'items' => [Items::class, 'status', ''],
]);
