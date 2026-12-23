{{--
resources/views/components/field-label.blade.php

A field's label with its "?" hint beside it. The button stays outside the label, so clicking "?" never focuses the
input or flips a checkbox. The same text is also a hidden description, which Flux links to the control.
Put it inside <flux:field>, in place of <flux:label>.

Usage:
<x-field-label label="Received Date & Time" badge="Optional" hint="When the stock arrived." />

Props: label, badge, hint (no "?" without it), description-id (for controls Flux can't link itself).
Extra attributes go to the label.
--}}
@props([
    'label',
    'badge' => null,
    'hint' => null,
    'descriptionId' => null,
])

<div data-field-label class="flex min-w-0 items-center gap-1">
    <flux:label :badge="$badge" {{ $attributes }}>{{ $label }}</flux:label>

    @if (filled($hint))
        <x-field-hint :label="$label">{{ $hint }}</x-field-hint>
    @endif
</div>

@if (filled($hint))
    <flux:description sr-only :id="$descriptionId">{{ $hint }}</flux:description>
@endif
