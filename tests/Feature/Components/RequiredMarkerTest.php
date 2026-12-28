<?php

use App\Livewire\Portal\RequestForm;
use Dom\HTMLDocument;
use Livewire\Livewire;

/*
 * The red * is drawn by CSS from the control's own aria-required, so that
 * attribute is what these tests look for.
 */

/**
 * @return array<string, bool> field label => whether its control is marked required
 */
function requiredByLabel(string $html): array
{
    $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
    $fields = [];

    foreach ($document->querySelectorAll('[data-flux-field]') as $field) {
        $label = $field->querySelector('[data-flux-label]');

        if ($label !== null) {
            // The label may carry an "Optional" badge after its text.
            $name = trim(strtok(trim($label->textContent), "\n"));
            $fields[$name] = $field->querySelector('[aria-required="true"], [required]') !== null;
        }
    }

    return $fields;
}

it('marks the required fields of the public request form, and not the email', function () {
    fakeAreaHierarchy();

    expect(requiredByLabel(Livewire::test(RequestForm::class)->html()))->toBe([
        'Your name' => true,
        'Immediate supervisor\'s name' => true,
        'Email' => false,
        'Requesting area' => true,
        'Purpose' => true,
        'Item' => true,
        'Quantity' => true,
    ]);
});

it('marks a searchable select only when it is required', function (string $required, bool $marked) {
    $html = (string) $this->withViewErrors([])->blade(
        '<x-searchable-select wire:model="itemId" label="Item" :options="[]" '.$required.' />'
    );

    expect(requiredByLabel($html))->toBe(['Item' => $marked]);
})->with([
    'required' => ['required', true],
    'not required' => ['', false],
]);
