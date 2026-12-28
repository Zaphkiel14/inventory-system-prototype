<div x-data x-init="$watch('$wire.step', () => setTimeout(() => $el.querySelector('[data-step-heading]')?.focus(), 60))">
    @if ($step === 'done')
        {{-- Submitted: hand over the tracking code --}}
        <flux:card wire:key="portal-step-done" wire:transition class="space-y-6">
            <flux:callout icon="check-circle" color="green">
                <flux:callout.heading data-step-heading tabindex="-1">{{ __('Request submitted') }}</flux:callout.heading>
                <flux:callout.text>
                    {{ __('Keep this tracking number. You will need it to check on your request.') }}
                </flux:callout.text>
            </flux:callout>

            <div class="flex flex-col items-center gap-3 text-center" x-data="{ copied: false }">
                <flux:text>{{ __('Your tracking number') }}</flux:text>
                <div class="flex items-center gap-2">
                    <span class="font-mono text-2xl font-semibold tracking-wider text-zinc-800 dark:text-white"
                        data-test="tracking-code">{{ $trackingCode }}</span>
                    <flux:button size="sm" variant="ghost" icon="clipboard" :aria-label="__('Copy tracking number')"
                        x-on:click="navigator.clipboard.writeText({{ \Illuminate\Support\Js::from($trackingCode) }}); copied = true; setTimeout(() => copied = false, 2000)" />
                </div>
                <flux:text size="sm" x-show="copied" x-cloak>{{ __('Copied!') }}</flux:text>
                <flux:text size="sm">{{ __('Reference: :number', ['number' => $requestNumber]) }}</flux:text>
                @if ($notifyEmail)
                    <flux:text size="sm" data-test="notify-email">{{ __('Updates will be sent to :email', ['email' => $notifyEmail]) }}</flux:text>
                @endif
            </div>

            <div class="flex flex-col-reverse justify-center gap-2 sm:flex-row">
                <flux:button variant="ghost" icon="plus" wire:click="startOver">{{ __('Submit another') }}</flux:button>
                <flux:button variant="primary" icon="magnifying-glass" wire:click="track">{{ __('Track this request') }}</flux:button>
            </div>
        </flux:card>

    @elseif ($step === 'review')
        {{-- Summary before submitting --}}
        @php
            $areaLabel = $this->areaOptions?->get((int) $form->administrative_area_id) ?? '—';
        @endphp

        <flux:card wire:key="portal-step-review" wire:transition class="space-y-6">
            <div>
                <flux:heading size="lg" level="2" data-step-heading tabindex="-1">{{ __('Review your request') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Check everything below. Nothing is sent until you confirm.') }}</flux:text>
            </div>

            <dl class="grid gap-4 sm:grid-cols-2">
                <div>
                    <flux:text size="sm">{{ __('Your name') }}</flux:text>
                    <flux:text variant="strong">{{ $form->requester_name }}</flux:text>
                </div>
                <div>
                    <flux:text size="sm">{{ __('Immediate supervisor\'s name') }}</flux:text>
                    <flux:text variant="strong">{{ $form->supervisor_name }}</flux:text>
                </div>
                <div>
                    <flux:text size="sm">{{ __('Requesting area') }}</flux:text>
                    <flux:text variant="strong">{{ $areaLabel }}</flux:text>
                </div>
                <div>
                    <flux:text size="sm">{{ __('Purpose') }}</flux:text>
                    <flux:text variant="strong">{{ $form->purpose }}</flux:text>
                </div>
                @if (filled($form->requester_email))
                    <div>
                        <flux:text size="sm">{{ __('Email') }}</flux:text>
                        <flux:text variant="strong">{{ $form->requester_email }}</flux:text>
                    </div>
                @endif
            </dl>

            <flux:table class="stack-table">
                <flux:table.columns>
                    <flux:table.column>{{ __('Item') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Requested') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Available') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($form->items as $i => $row)
                        @php
                            $item = $this->inventoryItems->get($row['inventory_item_id']);
                            $available = (int) ($item?->available_qty ?? 0);
                            $badge = $item ? ($this->stockBadges[$item->id] ?? null) : null;
                        @endphp
                        <flux:table.row :key="'summary-'.$i">
                            <flux:table.cell variant="strong">{{ $item?->name ?? '—' }}</flux:table.cell>
                            <flux:table.cell align="end" variant="strong">
                                {{ number_format((int) $row['requested_qty']) }} {{ $item?->unit }}
                            </flux:table.cell>
                            <flux:table.cell align="end">
                                <div class="flex flex-col items-start gap-1 md:items-end">
                                    @if ($badge)
                                        <x-stock-badge :badge="$badge" />
                                    @else
                                        —
                                    @endif
                                    @if ((int) $row['requested_qty'] > $available)
                                        <flux:text size="sm" color="amber" class="flex items-center gap-1 font-medium">
                                            <flux:icon.exclamation-triangle variant="micro" />
                                            {{ __('More than on hand') }}
                                        </flux:text>
                                    @endif
                                </div>
                            </flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>

            <flux:text size="sm">
                {{ trans_choice(':count item|:count different items', count($form->items), ['count' => count($form->items)]) }}.
                {{ __('An approver decides how much is dispensed, so you may receive less than requested.') }}
            </flux:text>

            <flux:error name="submit" />

            <div class="flex flex-col-reverse justify-end gap-2 sm:flex-row">
                <flux:button variant="ghost" icon="pencil-square" wire:click="edit">{{ __('Back to edit') }}</flux:button>
                <flux:button variant="primary" icon="paper-airplane" wire:click="submit">{{ __('Confirm & submit') }}</flux:button>
            </div>
        </flux:card>

    @else
        {{-- Request details and item lines --}}
        <flux:card wire:key="portal-step-form" wire:transition>
            <form wire:submit="review" class="space-y-6" data-focus-first-invalid="review">
                <div>
                    <flux:heading size="lg" level="2" data-step-heading tabindex="-1">{{ __('New request') }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Tell us who you are and what you need. You can request several items at once.') }}
                    </flux:text>
                </div>

                <div class="field-row grid gap-4 sm:grid-cols-2" data-tour="portal.requester">
                    <flux:input wire:model="form.requester_name" :label="__('Your name')" autocomplete="name" aria-required="true" />
                    <flux:input wire:model="form.supervisor_name" :label="__('Immediate supervisor\'s name')" aria-required="true" />
                </div>

                <flux:field>
                    <x-field-label :label="__('Email')" :badge="__('Optional')"
                        :hint="__('We\'ll email you when the status of this request changes. Without an email, your tracking number is the only way to follow the request.')" />
                    <flux:input type="email" wire:model="form.requester_email" autocomplete="email"
                        placeholder="you@example.com" />
                    <flux:error name="form.requester_email" />
                </flux:field>

                @if ($this->areaOptions === null)
                    <flux:callout icon="exclamation-triangle" color="red">
                        <flux:callout.heading>{{ __('Requesting areas could not be loaded') }}</flux:callout.heading>
                        <flux:callout.text>{{ __('Please try again in a few minutes.') }}</flux:callout.text>
                    </flux:callout>
                @else
                    <div data-tour="portal.designation">
                        <x-searchable-grouped-select wire:model="form.administrative_area_id" :label="__('Requesting area')"
                            :placeholder="__('Select your requesting area')"
                            :groups="$this->areaGroups" required />
                    </div>
                @endif

                <flux:input wire:model="form.purpose" :label="__('Purpose')"
                    :placeholder="__('e.g. Monthly office supplies for the records section')" aria-required="true" />

                {{-- Line items --}}
                <div class="space-y-3" data-tour="portal.items">
                    <div class="flex items-center justify-between">
                        <flux:heading>{{ __('Items') }}</flux:heading>
                        <flux:button size="sm" variant="ghost" icon="plus" type="button" wire:click="addItem"
                            data-tour="portal.add-item">
                            {{ __('Add item') }}
                        </flux:button>
                    </div>

                    <flux:error name="form.items" :deep="false" />

                    @foreach ($form->items as $i => $row)
                        @php
                            $item = $this->inventoryItems->get($row['inventory_item_id']);
                            $available = (int) ($item?->available_qty ?? 0);
                            $requested = (int) $row['requested_qty'];
                        @endphp

                        <flux:card size="sm" wire:key="request-line-{{ $row['uid'] ?? 'index-'.$i }}" wire:transition class="space-y-3">
                            <div class="flex items-start gap-3">
                                <div class="field-row grid flex-1 gap-4 sm:grid-cols-[minmax(0,1fr)_10rem]">
                                    <x-searchable-select wire:model.live="form.items.{{ $i }}.inventory_item_id"
                                        :label="__('Item')" :placeholder="__('Select item')"
                                        :options="$this->inventoryItems->map(fn ($inventoryItem) => [
                                            'value' => $inventoryItem->id,
                                            'label' => $inventoryItem->name,
                                            'badge' => $this->stockBadges[$inventoryItem->id] ?? null,
                                        ])->values()" required />

                                    <flux:input type="number" min="1"
                                        wire:model.live.debounce.300ms="form.items.{{ $i }}.requested_qty"
                                        :label="__('Quantity')" aria-required="true" />
                                </div>

                                @if (count($form->items) > 1)
                                    <flux:button size="sm" variant="ghost" color="red" icon="trash" type="button"
                                        class="mt-6" wire:click="removeItem({{ $i }})"
                                        aria-label="{{ __('Remove item :n', ['n' => $i + 1]) }}" />
                                @endif
                            </div>

                            @if ($item && $requested > $available)
                                <flux:text size="sm" color="amber">
                                    {{ __('Requesting more than is on hand — the approver may dispense less.') }}
                                </flux:text>
                            @endif
                        </flux:card>
                    @endforeach
                </div>

                <flux:separator variant="subtle" />

                <div class="flex justify-end">
                    <flux:button type="submit" variant="primary" icon:trailing="arrow-right"
                        :disabled="$this->areaOptions === null" data-tour="portal.submit">
                        {{ __('Review request') }}
                    </flux:button>
                </div>
            </form>
        </flux:card>
    @endif
</div>
