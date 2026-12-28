{{--
resources/views/components/term-tip.blade.php

Explains a short term on hover, keyboard focus and tap. Use it at the first use of a term on a page.

Usage: <x-term-tip term="RIS" />                        known terms: FEFO, FIFO, RIS, ICS, PAR
       <x-term-tip term="Free to approve">Plain-text explanation.</x-term-tip>
--}}
@props(['term'])

@php
    $known = [
        'FEFO' => 'First expired, first out. Items with an expiry date are issued from the batch that expires soonest.',
        'FIFO' => 'First in, first out. Items without an expiry date are issued from the oldest batch first.',
        'RIS' => 'Requisition and Issue Slip. The form that records what was requested, approved and issued.',
        'ICS' => 'Inventory Custodian Slip. Records semi-expendable property issued to a person who is accountable for it.',
        'PAR' => 'Property Acknowledgment Receipt. Records property, plant and equipment issued to an accountable person.',
    ];
    $tipId = 'term-tip-'.\Illuminate\Support\Str::uuid()->toString();
@endphp

<span x-data="{ open: false }" x-on:keydown.escape.stop="open = false" x-on:mouseleave="open = false"
    x-on:click.outside="open = false" {{ $attributes->class('inline-block') }}>
    <button type="button" x-ref="trigger" aria-describedby="{{ $tipId }}" :aria-expanded="open"
        class="cursor-help rounded-sm underline decoration-dotted decoration-zinc-400 underline-offset-2 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent"
        x-on:mouseenter="open = true" x-on:click="open = true"
        x-on:focus="if ($el.matches(':focus-visible')) open = true" x-on:blur="open = false">{{ $term }}</button>

    <span id="{{ $tipId }}" role="tooltip" x-show="open" x-cloak x-anchor.bottom-start.offset.6="$refs.trigger"
        class="z-50 w-64 max-w-[calc(100vw-2rem)] rounded-md bg-zinc-800 px-2.5 py-2 text-start text-xs font-medium normal-case leading-snug tracking-normal text-white shadow-lg dark:border dark:border-white/10 dark:bg-zinc-700">
        {{ $slot->isEmpty() ? ($known[$term] ?? '') : $slot }}
    </span>
</span>