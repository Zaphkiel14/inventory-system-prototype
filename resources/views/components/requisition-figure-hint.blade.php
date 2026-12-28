{{--
resources/views/components/requisition-figure-hint.blade.php

The "?" that explains a figure in the request windows. The wording lives here, so the column header, the phone cards
and the walkthrough's demo copies always say the same thing.

Usage: in the column header   <x-requisition-figure-hint figure="free" />
       in the cell, on phones <x-requisition-figure-hint figure="free" :item="$name" class="align-middle md:hidden" />

On phones the tables turn into cards and hide their headers, so the cell carries its own "?". Pass the item there:
it keeps each tooltip's id unique and tells screen readers which line it is about.
--}}
@props(['figure', 'item' => null])

@php
    [$name, $text] = match ($figure) {
        'free' => ['Free to approve', 'What you can still promise: unexpired stock on hand, minus what is already approved for other requests but not yet released. Amber means it is less than requested.'],
        'outstanding' => ['Outstanding', 'Approved but not yet released.'],
        'outstanding-closed' => ['Outstanding', 'Approved but not yet released. It is 0 once the balance is closed.'],
        'on-hand' => ['On Hand', 'Unexpired stock you can release now. Amber means it is less than what is outstanding.'],
        'drawn-from' => ['Drawn From', 'The batches this stock will come from, picked for you: earliest expiry first for items that expire (FEFO), otherwise oldest delivery first (FIFO).'],
        'available' => ['Available', 'Stock on hand when the request was submitted, not today\'s stock.'],
    };
@endphp

<x-field-hint :label="$item === null ? $name : $name.' for '.$item" {{ $attributes }}>{{ $text }}</x-field-hint>
