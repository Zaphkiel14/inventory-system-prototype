<?php

use App\Enums\AuditAction;
use App\Enums\PropertyClass;
use App\Livewire\Monitoring\AuditLogs as AuditLogsPage;
use App\Livewire\PropertyManagement\PropertyTagQueue;
use App\Models\AuditLogs;
use App\Models\PropertyDocumentLines;
use App\Models\PropertyDocuments;
use App\Models\PropertyTags;
use App\Models\Requisitions;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('crafted date filter values do not error', function (string $component, string $value) {
    Livewire::test($component)
        ->set('from', $value)
        ->set('to', $value)
        ->assertOk();
})->with([
    'audit logs' => AuditLogsPage::class,
    'tag queue' => PropertyTagQueue::class,
])->with([
    'sql' => "2026-01-01' OR '1'='1",
    'impossible day' => '2026-02-30',
    'year zero' => '0000-01-01',
    'last year' => '9999-12-31',
    'trailing newline' => "2026-01-01\n",
    'trailing nul' => "2026-01-01\0",
    'relative words' => 'next monday',
    'huge' => str_repeat('9', 5000),
]);

test('an upper bound of the last four-digit day still lists earlier records', function () {
    $this->travelTo('2026-11-10 12:00:00');
    AuditLogs::record(AuditAction::RisPatternOverride, Requisitions::factory()->approved()->create(), [], [], 'earlier');

    $page = Livewire::test(AuditLogsPage::class)
        ->set('action', AuditAction::RisPatternOverride->value)
        ->set('to', '9999-12-31');

    expect($page->instance()->logs->total())->toBe(1);
});

test('an upper bound of the last four-digit day still lists earlier property tags', function () {
    $document = PropertyDocuments::factory()->ics(PropertyClass::Splv)->finalized()->create(['document_date' => '2026-11-10']);
    $tag = PropertyTags::factory()->for(PropertyDocumentLines::factory()->for($document, 'document'), 'line')->create();

    $page = Livewire::test(PropertyTagQueue::class)->set('to', '9999-12-31');

    expect($page->instance()->tags->getCollection()->pluck('id')->all())->toBe([$tag->id]);
});
