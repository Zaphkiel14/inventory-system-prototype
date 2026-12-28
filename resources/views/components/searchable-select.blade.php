{{--
resources/views/components/searchable-select.blade.php

Single-select dropdown with a search box (free alternative to Flux Pro's
searchable listbox). Same Alpine pattern as x-pillbox.

Usage:
<x-searchable-select wire:model="form.area_id" label="Requesting Area" :options="$areas" />

Options: a [value => label] map, or a list of ['value' => ..., 'label' => ..., 'description' => ...]
(description is an optional second line in the list). An option may also carry
'badge' => ['text' => ..., 'color' => 'green|amber|orange|red', 'level' => ...], shown beside the label (in the
list and in the field once chosen); level is read to screen readers only.
Props: label, badge, hint ("?" tooltip beside the label), description, description:trailing, placeholder, empty-message, disabled, required (red * after the label and aria-required on the trigger).
--}}
@php $descriptionTrailing = $attributes->pluck('description:trailing'); @endphp

@props([
    'options' => [],
    'label' => null,
    'badge' => null,
    'description' => null,
    'hint' => null,
    'placeholder' => 'Select...',
    'emptyMessage' => 'No results found.',
    'disabled' => false,
    'required' => false,
])

@php
    $model = $attributes->wire('model');
    $name = $model->value();
    $live = $model->hasModifier('live');

    $normalized = collect($options)
        ->map(fn ($option, $key) => is_array($option)
            ? ['value' => $option['value'], 'label' => (string) $option['label'], 'description' => $option['description'] ?? null, 'badge' => $option['badge'] ?? null]
            : ['value' => $key, 'label' => (string) $option])
        ->values();

    // One server-rendered badge per colour in use, so Tailwind never sees class names built in JS.
    $badgeColors = $normalized->pluck('badge.color')->filter()->unique();

    $hasError = $name && $errors->has($name);

    $uid = 'picker-'.\Illuminate\Support\Str::slug(str_replace('.', '-', $name ?: uniqid()));
    $accessibleName = $label ?: ($attributes->get('aria-label') ?: $placeholder);
@endphp

<flux:field {{ $attributes->whereDoesntStartWith('wire:model')->except('aria-label') }}>
    @if ($label && $hint)
        <x-field-label :label="$label" :badge="$badge" :hint="$hint" :description-id="$uid.'-hint'" id="{{ $uid }}-label" />
    @elseif ($label)
        <flux:label :badge="$badge" id="{{ $uid }}-label">{{ $label }}</flux:label>
    @endif

    @if ($description)
        <flux:description>{{ $description }}</flux:description>
    @endif

    <div class="relative w-full min-w-0" x-data="{
            open: false,
            search: '',
            active: 0,
            options: @js($normalized),
            selected: $wire.$entangle('{{ $name }}'{{ $live ? ', true' : '' }}),
            disabled: @js($disabled),

            get current() {
                return this.options.find(o => String(o.value) === String(this.selected)) ?? null
            },
            get filtered() {
                const q = this.search.trim().toLowerCase()
                return q ? this.options.filter(o => o.label.toLowerCase().includes(q)) : this.options
            },
            choose(option) {
                if (this.disabled || !option) return
                this.selected = option.value
                this.search = ''
                this.close(true)
                this.$dispatch('field-edited')
            },
            close(returnFocus = false) {
                this.open = false
                if (returnFocus) this.$nextTick(() => this.$refs.trigger.focus())
            },
            get activeId() {
                return this.open && this.filtered.length ? @js($uid) + '-option-' + this.active : null
            },
            show() {
                if (this.disabled) return
                this.open = true
                this.$nextTick(() => this.$refs.search?.focus())
            },
            move(step) {
                if (!this.open) return this.show()
                const count = this.filtered.length
                if (!count) return
                this.active = (this.active + step + count) % count
                this.$nextTick(() => this.$refs.list
                    .querySelector(`[data-index='${this.active}']`)
                    ?.scrollIntoView({ block: 'nearest' }))
            },
        }" x-init="$watch('search', () => active = 0)" x-on:click.outside="open = false"
        x-on:keydown.escape="if (open) { $event.preventDefault(); $event.stopPropagation(); close(true) }"
        x-on:focusout="if (! $el.contains($event.relatedTarget)) open = false">

        {{-- Trigger --}}
        <button type="button" x-ref="trigger" x-on:mousedown.prevent x-on:click="open ? close(true) : show()"
            x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
            @if ($disabled) disabled @endif
            @class([
                'flex min-h-10 w-full items-center gap-2 py-1.5 rounded-lg border bg-white ps-3 pe-2 text-start text-sm shadow-xs',
                'border-zinc-200 border-b-zinc-300/80 dark:border-white/10 dark:bg-white/10',
                'border-red-500 dark:border-red-400' => $hasError,
                'cursor-not-allowed opacity-50' => $disabled,
            ])
            role="combobox" aria-haspopup="listbox" aria-controls="{{ $uid }}-list" x-bind:aria-expanded="open"
            aria-labelledby="{{ $uid }}-name {{ $uid }}-value" @if ($hasError) aria-invalid="true" @endif
            @if ($required) aria-required="true" @endif
            @if ($label && $hint) aria-describedby="{{ $uid }}-hint" @endif>
            <span id="{{ $uid }}-name" class="sr-only">{{ $accessibleName }}</span>
            {{-- With badges: the name truncates from sm up so the field keeps its height; on phones it wraps instead --}}
            <span id="{{ $uid }}-value" @class([
                'min-w-0 flex-1 break-words',
                'flex flex-wrap items-center gap-x-2 gap-y-1 sm:flex-nowrap' => $badgeColors->isNotEmpty(),
            ])>
                <span @class(['text-zinc-700 dark:text-zinc-100', 'min-w-0 sm:truncate' => $badgeColors->isNotEmpty()])
                    x-show="current" x-text="current?.label" x-bind:title="current?.label"></span>
                <span class="text-zinc-400 dark:text-zinc-300" x-show="! current">{{ $placeholder }}</span>
                @foreach ($badgeColors as $color)
                    <template x-if="current?.badge?.color === '{{ $color }}'">
                        <flux:badge size="sm" :color="$color" class="shrink-0 whitespace-nowrap">
                            <span x-text="current.badge.text"></span>
                            <span class="sr-only" x-text="', ' + current.badge.level"></span>
                        </flux:badge>
                    </template>
                @endforeach
            </span>
            <flux:icon.chevron-down variant="mini" class="size-4 shrink-0 text-zinc-400 transition-transform"
                x-bind:class="open && 'rotate-180'" />
        </button>

        {{-- Panel: floats above everything (resources/js/float-panel.js), so it never makes a modal scroll --}}
        <div popover="manual" wire:ignore.self x-float-panel="open" x-on:mousedown="if ($event.target !== $refs.search) $event.preventDefault()"
            class="fixed m-0 overflow-hidden rounded-lg border border-zinc-200 bg-white shadow-lg dark:border-zinc-600 dark:bg-zinc-700">
            <div class="border-b border-zinc-200 p-2 dark:border-zinc-600">
                <input x-ref="search" type="text" x-model="search" autocomplete="off"
                    role="combobox" aria-autocomplete="list" aria-controls="{{ $uid }}-list"
                    x-bind:aria-expanded="open" x-bind:aria-activedescendant="activeId"
                    aria-label="{{ __('Search :field', ['field' => $accessibleName]) }}"
                    placeholder="{{ __('Search...') }}"
                    x-on:keydown.arrow-down.prevent="move(1)" x-on:keydown.arrow-up.prevent="move(-1)"
                    x-on:keydown.enter.prevent="choose(filtered[active])"
                    class="w-full rounded-md border-0 bg-zinc-100 px-2 py-1.5 text-sm text-zinc-700 outline-none placeholder:text-zinc-400 dark:bg-zinc-800 dark:text-zinc-100" />
            </div>

            <ul x-ref="list" id="{{ $uid }}-list" role="listbox" tabindex="-1" aria-label="{{ $accessibleName }}" class="max-h-60 overflow-y-auto overscroll-contain p-1">
                <template x-for="(option, index) in filtered" :key="option.value">
                    <li role="option" x-bind:id="@js($uid) + '-option-' + index" x-bind:data-index="index" x-bind:aria-selected="current?.value === option.value"
                        x-on:mousedown.prevent x-on:click="choose(option)" x-on:mouseenter="active = index"
                        class="flex cursor-pointer select-none items-center gap-2 rounded-md px-2.5 py-2 text-sm text-zinc-700 dark:text-zinc-100"
                        x-bind:class="active === index && 'bg-zinc-100 dark:bg-zinc-600'">
                        <span class="flex size-4 shrink-0 items-center justify-center text-(--color-accent-content)">
                            <flux:icon.check variant="micro" class="size-4"
                                x-show="current && String(current.value) === String(option.value)" />
                        </span>
                        {{-- With badges: name on the left, badge at the right edge; it drops below only if it can't fit --}}
                        <span @class([
                            'min-w-0 break-words',
                            'flex flex-1 flex-wrap items-center gap-x-2 gap-y-1' => $badgeColors->isNotEmpty(),
                        ])>
                            <span @class(['min-w-24 flex-1' => $badgeColors->isNotEmpty()])>
                                <span class="block" x-text="option.label"></span>
                                <span class="block text-xs text-zinc-500 dark:text-zinc-400" x-show="option.description"
                                    x-text="option.description"></span>
                            </span>
                            @foreach ($badgeColors as $color)
                                <template x-if="option.badge?.color === '{{ $color }}'">
                                    <flux:badge size="sm" :color="$color" class="shrink-0 whitespace-nowrap">
                                        <span x-text="option.badge.text"></span>
                                        <span class="sr-only" x-text="', ' + option.badge.level"></span>
                                    </flux:badge>
                                </template>
                            @endforeach
                        </span>
                    </li>
                </template>
            </ul>

            <div class="px-3 py-5 text-center text-sm text-zinc-500 dark:text-zinc-400" x-show="! filtered.length">
                {{ $emptyMessage }}
            </div>
        </div>
    </div>

    @if ($name)
        <flux:error :name="$name" />
    @endif

    @if ($descriptionTrailing)
        <flux:description>{{ $descriptionTrailing }}</flux:description>
    @endif
</flux:field>
