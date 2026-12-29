<?php

use App\Livewire\Inventory\ItemCreateForm;
use App\Livewire\Inventory\ItemEditForm;
use App\Livewire\Onboarding\Tour;
use App\Models\InventoryItems;
use App\Models\User;
use Livewire\Livewire;

function hintXPath(string $html): DOMXPath
{
    $document = new DOMDocument;

    // Flux renders custom elements (ui-label, ui-field), which libxml reports as errors.
    $previous = libxml_use_internal_errors(true);
    $document->loadHTML('<?xml encoding="utf-8"?>'.$html);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);

    return new DOMXPath($document);
}

function assertRendersHint(string $html, string $label, string $text): void
{
    $xpath = hintXPath($html);

    $buttons = $xpath->query('//button[@data-field-hint]');

    expect($buttons)->toHaveCount(1)
        ->and($buttons->item(0)->getAttribute('type'))->toBe('button')
        ->and($buttons->item(0)->getAttribute('aria-label'))->toBe("About {$label}")
        ->and($xpath->query('//button[@data-field-hint][ancestor::ui-label]'))->toHaveCount(0)
        ->and(trim($xpath->query('//*[@role="tooltip"][@popover="manual"]')->item(0)?->textContent ?? ''))->toBe($text)
        ->and(trim($xpath->query('//ui-description')->item(0)?->textContent ?? ''))->toBe($text);
}

function assertRendersNoHint(string $html): void
{
    $xpath = hintXPath($html);

    expect($xpath->query('//*[@data-field-hint]'))->toHaveCount(0)
        ->and($xpath->query('//*[@role="tooltip"]'))->toHaveCount(0)
        ->and($xpath->query('//ui-description'))->toHaveCount(0);
}

dataset('hinted fields', [
    'field label' => '<x-field-label label="Delivery" :hint="$hint" />',
    'datetime picker' => '<x-datetime-picker wire:model="form.value" label="Delivery" :hint="$hint" />',
    'date picker' => '<x-date-picker wire:model="form.value" label="Delivery" :hint="$hint" />',
    'searchable select' => '<x-searchable-select wire:model="form.value" label="Delivery" :hint="$hint" />',
    'searchable grouped select' => '<x-searchable-grouped-select wire:model="form.value" label="Delivery" :hint="$hint" />',
    'pillbox' => '<x-pillbox wire:model="form.value" label="Delivery" :hint="$hint" />',
]);

it('explains a field through a hint button, tooltip and description', function (string $template) {
    $view = $this->withViewErrors([])->blade($template, ['hint' => 'When the goods arrived.']);

    assertRendersHint((string) $view, 'Delivery', 'When the goods arrived.');
})->with('hinted fields');

it('adds no hint button or description to a field without a hint', function (string $template) {
    $view = $this->withViewErrors([])->blade($template, ['hint' => null]);

    assertRendersNoHint((string) $view);
})->with('hinted fields');

it('escapes markup in hint text', function (string $template) {
    $this->withViewErrors([])
        ->blade($template, ['hint' => '<img src=x onerror=alert(1)>'])
        ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
        ->assertDontSee('<img src=x', false);
})->with('hinted fields');

it('keeps the hints on the add item form after a failed save', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test(ItemCreateForm::class)
        ->call('save')
        ->assertHasErrors(['form.item_code' => 'required', 'form.name' => 'required', 'form.unit' => 'required'])
        ->assertSee('The item code field is required.')
        ->assertSeeHtml('aria-label="About Requires Expiry"')
        ->assertSee('Item has an expiration date.')
        ->assertSeeHtml('aria-label="About Active"')
        ->assertSee('Item is available for use.')
        ->assertSeeHtml('aria-label="About Is Property (Equipment / Semi-Expendable)"')
        ->assertSee('Issued units go on an ICS or PAR instead of being consumed.')
        ->assertSeeHtml('aria-label="About Default Useful Life (Years)"');
});

function itemNameHint(): string
{
    return 'Enter the exact full name: brand, model or size, and what the product is. Example: "Epson 005 Black Ink Bottle", not "Black ink" or "Epson 005".';
}

function assertItemNameIsHinted(string $html): DOMElement
{
    $xpath = hintXPath($html);
    $field = '//ui-field[.//button[@aria-label="About Item Name"]]';

    expect($xpath->query($field))->toHaveCount(1)
        ->and(trim($xpath->query($field.'//*[@role="tooltip"]')->item(0)->textContent))->toBe(itemNameHint())
        ->and(trim($xpath->query($field.'//ui-description')->item(0)->textContent))->toBe(itemNameHint())
        ->and($xpath->query($field.'//input'))->toHaveCount(1);

    return $xpath->query($field.'//input')->item(0);
}

it('explains the item name on the add item form and still requires it', function () {
    $this->actingAs(User::factory()->create());

    $page = Livewire::test(ItemCreateForm::class)
        ->call('save')
        ->assertHasErrors(['form.name' => 'required'])
        ->assertSee('The name field is required.');

    expect(assertItemNameIsHinted($page->html())->hasAttribute('required'))->toBeTrue();
});

it('explains the item name on the edit item form and still requires it', function () {
    $this->actingAs(User::factory()->create());

    $page = Livewire::test(ItemEditForm::class)
        ->call('edit', InventoryItems::factory()->create()->id)
        ->set('form.name', '')
        ->call('save')
        ->assertHasErrors(['form.name' => 'required'])
        ->assertSee('The name field is required.');

    expect(assertItemNameIsHinted($page->html())->hasAttribute('required'))->toBeTrue();
});

it('explains the item name in the walkthrough copy of the add item window', function () {
    fakeAreaHierarchy();

    $page = Livewire::actingAs(User::factory()->needsOnboarding()->create())
        ->test(Tour::class, ['step' => 'items']);

    expect(assertItemNameIsHinted($page->html())->getAttribute('aria-required'))->toBe('true');
});
