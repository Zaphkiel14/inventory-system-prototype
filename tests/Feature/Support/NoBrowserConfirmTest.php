<?php

use App\Models\User;
use Illuminate\Support\Facades\Blade;

test('no view uses a wire:confirm attribute', function () {
    $offenders = collect(File::allFiles(resource_path('views')))
        ->filter(fn ($file) => str_contains($file->getContents(), 'wire:confirm='))
        ->map(fn ($file) => $file->getRelativePathname())
        ->values()
        ->all();

    expect($offenders)->toBe([]);
});

test('the staff layout carries the shared confirmation dialog', function () {
    $this->actingAs(User::factory()->create());
    fakeAreaHierarchy();

    $this->get(route('dashboard'))->assertOk()->assertSee('confirm-action', false);
});

test('a dialog given a label renders it as the accessible name of the dialog element', function () {
    $html = Blade::render('<flux:modal name="demo" label="Delete this supplier?"><flux:heading level="2">Delete this supplier?</flux:heading></flux:modal>');

    expect(preg_match('~<dialog[^>]*aria-label="Delete this supplier\?"~s', $html))->toBe(1);
});
