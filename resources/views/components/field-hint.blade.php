{{--
resources/views/components/field-hint.blade.php

The "?" beside a field's label. Explains the field on hover, keyboard focus and tap (resources/js/field-hint.js).
The tooltip sits in the browser's top layer, so a modal neither clips it nor scrolls.

Usually used through <x-field-label hint="...">, which also links the text to the input for screen readers.

Usage: <x-field-hint label="Received Date & Time">When the stock arrived.</x-field-hint>
--}}
@props(['label'])

@php
    // Built from the Livewire component and label, not random, so updates keep the same id.
    $tipId = 'field-hint-'.substr(md5(app('view')->shared('__livewire')?->getId().'|'.$label), 0, 10);
@endphp

<span {{ $attributes->class('inline-flex shrink-0') }} x-data="fieldHint" x-on:mouseenter="show()"
    x-on:mouseleave="leave()" x-on:click.outside="hide()">
    <button type="button" data-field-hint aria-label="{{ __('About :field', ['field' => $label]) }}"
        aria-describedby="{{ $tipId }}" x-ref="button" x-on:click.prevent="show()"
        x-on:focus="$el.matches(':focus-visible') && show()" x-on:blur="hide()"
        class="-my-1 inline-flex size-6 cursor-help items-center justify-center rounded-full text-zinc-500 hover:text-zinc-800 focus-visible:outline-2 focus-visible:outline-accent dark:text-zinc-300 dark:hover:text-white">
        <flux:icon.question-mark-circle variant="outline" class="size-4.5 [&_path]:[stroke-width:1.8]" />
    </button>

    <span id="{{ $tipId }}" role="tooltip" popover="manual" wire:ignore.self x-ref="tip"
        x-on:mousedown.prevent
        class="fixed inset-auto m-0 w-max max-w-[min(16rem,calc(100vw-1rem))] overflow-visible whitespace-normal rounded-md border-0 bg-zinc-800 px-2.5 py-2 text-start text-xs font-medium normal-case leading-snug tracking-normal text-white shadow-lg dark:border dark:border-white/10 dark:bg-zinc-700">{{ $slot }}</span>
</span>
