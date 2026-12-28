<div>
    <flux:modal name="property-document-editor" class="w-[1200px] max-w-[95vw]" :dismissible="false" :escapable="false" :closable="false" wire:close="close">
        <div x-data="unsavedGuard('property-document-editor')" data-focus-first-invalid="save finalize">
        <div class="absolute top-0 end-0 mt-4 me-4">
            <flux:button variant="ghost" icon="x-mark" size="sm" type="button" aria-label="Close" x-on:click="tryClose()" />
        </div>

        <x-skeleton.modal wire:loading.block wire:target="__dispatch" :fields="6" :columns="2" :table="3" label="Loading document…" />

        <div wire:loading.remove wire:target="__dispatch">
        @if ($form->type !== '')
            @php
                $isIcs = $form->type === \App\Enums\PropertyDocumentType::Ics->value;
                $finalized = $this->isFinalized;
                $document = $this->document;
                $classes = $this->lineClasses;
                $icsClass = \App\Enums\PropertyClass::tryFrom($form->ics_class);
                $typeLabel = $isIcs ? 'ICS' : 'PAR';
                $numberExample = $isIcs ? (($icsClass?->value === 'sphv' ? 'SPHV' : 'SPLV').'-2026-10-062') : '2026-01-003';
                $fromHeading = $isIcs ? 'Received from' : 'Issued by';
                $propertyNumberLead = $form->propertyNumberLead();
                $propertyNumberExample = now()->format('Y-m').'-0001';
            @endphp

            <div class="space-y-6"
                x-data="{
                    peso(value) {
                        const amount = parseFloat(value);
                        return Number.isFinite(amount)
                            ? '₱' + amount.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
                            : '—';
                    },
                    lineTotal(line) {
                        const qty = parseFloat(line?.quantity);
                        const cost = parseFloat(line?.unit_cost);
                        return Number.isFinite(qty) && Number.isFinite(cost) ? qty * cost : null;
                    },
                    grandTotal() {
                        return Object.values($wire.form.lines ?? {}).reduce((sum, line) => sum + (this.lineTotal(line) ?? 0), 0);
                    },
                }">

                {{-- Header --}}
                <div class="pr-8">
                    <div class="flex flex-wrap items-center gap-2">
                        <flux:heading size="lg" level="2">
                            @if (filled($document?->document_number))
                                {{ $typeLabel }} {{ $document->document_number }}
                            @elseif ($document)
                                Draft {{ $typeLabel }} #{{ $document->id }}
                            @else
                                New {{ $isIcs && $icsClass ? strtoupper($icsClass->value).' ' : '' }}{{ $typeLabel }}
                            @endif
                        </flux:heading>

                        @if ($isIcs && $icsClass)
                            <flux:badge size="sm" :color="$icsClass->color()">{{ $icsClass->label() }}</flux:badge>
                        @endif

                        @if ($document?->status)
                            <flux:badge size="sm" :color="$document->status->color()">{{ $document->status->label() }}</flux:badge>
                        @endif
                    </div>

                    <flux:text class="mt-1">
                        @if ($finalized)
                            Finalized{{ $document->finalized_at ? ' on '.$document->finalized_at->format('M d, Y') : '' }}.
                            Corrections need a reason and are written to the audit log.
                        @else
                            {{ $isIcs ? 'Inventory Custodian Slip' : 'Property Acknowledgment Receipt' }}.
                            Drafts can be changed freely until they're finalized. Fields marked * are needed to finalize.
                        @endif
                    </flux:text>
                </div>

                @error('form.document_id')
                    <flux:callout icon="exclamation-triangle" color="red">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror

                {{-- Document --}}
                <div class="field-row grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <flux:input wire:model.blur="form.document_number" label="{{ $typeLabel }} No."
                        class:input="font-mono" placeholder="{{ $numberExample }}" aria-required="true" />

                    <flux:input wire:model="form.fund_cluster" label="Fund Cluster"
                        placeholder="e.g. 05 - Internally Generated Funds" aria-required="true" />

                    <x-date-picker wire:model="form.document_date" label="Date" required />

                    <flux:input wire:model="form.iar_number" label="IAR No." badge="Optional" />
                </div>

                @if ($form->patternMismatch())
                    <div class="space-y-3" wire:key="document-pattern-override" wire:transition>
                        <flux:callout icon="exclamation-triangle" color="amber">
                            <flux:callout.heading>{{ $typeLabel }} No. doesn't match the usual pattern</flux:callout.heading>
                            <flux:callout.text>
                                Check the number. To save it anyway, say why below. The reason is written to the audit log.
                            </flux:callout.text>
                        </flux:callout>

                        <flux:textarea wire:model="form.pattern_override_reason" label="Override reason" rows="2"
                            placeholder="Why this number is correct as typed" aria-required="true" />
                    </div>
                @endif

                {{-- Signatories --}}
                <div class="grid gap-4 md:grid-cols-2">
                    <flux:fieldset class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                        <div class="flex items-center gap-1">
                            <flux:legend>{{ $fromHeading }}</flux:legend>
                            <x-field-hint :label="$fromHeading">The person issuing the property.</x-field-hint>
                        </div>
                        <flux:description sr-only>The person issuing the property.</flux:description>
                        <div class="mt-3 space-y-3">
                            <flux:input wire:model="form.from_name" label="Name" aria-required="true" />
                            <div class="field-row grid gap-3 sm:grid-cols-2">
                                <flux:input wire:model="form.from_position" label="Position/Office" aria-required="true" />
                                <x-date-picker wire:model="form.from_date" label="Date" clearable />
                            </div>
                        </div>
                    </flux:fieldset>

                    <flux:fieldset class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                        <div class="flex items-center gap-1">
                            <flux:legend>Received by</flux:legend>
                            <x-field-hint label="Received by">The accountable person.</x-field-hint>
                        </div>
                        <flux:description sr-only>The accountable person.</flux:description>
                        <div class="mt-3 space-y-3">
                            <flux:input wire:model="form.to_name" label="Name" aria-required="true" />
                            <div class="field-row grid gap-3 sm:grid-cols-2">
                                <flux:input wire:model="form.to_position" label="Position/Office" aria-required="true" />
                                <x-date-picker wire:model="form.to_date" label="Date" clearable />
                            </div>
                        </div>
                    </flux:fieldset>
                </div>

                {{-- Location: keyed by document, so the picker's Alpine state never carries over to the next one --}}
                <flux:fieldset class="rounded-lg border border-zinc-200 p-4 dark:border-white/10"
                    wire:key="document-location-{{ $document?->id ?? 'new' }}">
                    <flux:legend>Location</flux:legend>
                    <flux:description>
                        Where the property is kept, as shown in the Property Register.
                        {{ $finalized ? 'Changing it needs a reason for the correction.' : 'An office is needed to finalize.' }}
                    </flux:description>
                    <div class="mt-3 grid items-start gap-3 md:grid-cols-2">
                        <div>
                            <x-searchable-grouped-select wire:model="form.location_area_id" label="Office"
                                placeholder="Select an office..." :groups="$this->locationOptions" :required="! ($finalized && $document?->location_area_id === null)" />
                            {{-- The saved office can drop out of the picker (areas API down, or office removed) --}}
                            @if (filled($document?->location) && ! $this->locationOptions->contains(fn ($group) => isset($group['options'][$document->location_area_id])))
                                <flux:text size="sm" class="mt-1">Recorded as {{ $document->location }}.</flux:text>
                            @endif
                            <flux:button size="xs" variant="ghost" icon="x-mark" class="mt-1" x-cloak
                                x-show="$wire.form.location_area_id" data-edits x-on:click="$wire.form.location_area_id = ''">
                                Clear office
                            </flux:button>
                        </div>
                        <flux:input wire:model="form.location_detail" label="Room / location detail"
                            placeholder="e.g. Room 204, stock cabinet" />
                    </div>
                </flux:fieldset>

                {{-- Lines --}}
                <div class="space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <flux:heading>Items</flux:heading>
                        <flux:text>
                            Total
                            <span class="font-semibold tabular-nums text-zinc-800 dark:text-white" x-text="peso(grandTotal())"></span>
                        </flux:text>
                    </div>

                    <flux:error name="form.lines" :deep="false" />

                    @foreach ($form->lines as $i => $line)
                        @php
                            $fromIssuance = filled($line['issued_property_unit_id'] ?? null);
                            $lineClass = \App\Enums\PropertyClass::tryFrom((string) ($classes[$i] ?? ''));
                        @endphp

                        <div wire:key="document-line-{{ filled($line['id'] ?? null) ? $line['id'] : 'new-'.$i }}" wire:transition
                            class="space-y-3 rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                            <div class="flex flex-wrap items-center gap-2">
                                <flux:text variant="strong" class="font-medium">Line {{ $loop->iteration }}</flux:text>

                                @if ($lineClass)
                                    <flux:badge size="sm" :color="$lineClass->color()">{{ $lineClass->label() }}</flux:badge>
                                @endif

                                @if ($fromIssuance)
                                    <flux:tooltip content="Quantity, unit and unit cost come from the issued unit and can't be changed here.">
                                        <flux:badge size="sm" color="zinc" icon="truck">From issuance</flux:badge>
                                    </flux:tooltip>
                                @endif

                                <div class="ms-auto flex items-center gap-3">
                                    <flux:text size="sm">
                                        Line total
                                        <span class="font-medium tabular-nums text-zinc-800 dark:text-white"
                                            x-text="peso(lineTotal($wire.form.lines[{{ $i }}]))"></span>
                                    </flux:text>

                                    @if (! $finalized && ! $fromIssuance)
                                        <flux:button size="xs" variant="ghost" icon="trash" class="text-red-500 hover:text-red-600"
                                            wire:click="removeLine({{ $i }})" data-edits aria-label="Remove line {{ $loop->iteration }}" />
                                    @endif
                                </div>
                            </div>

                            @error('form.lines.'.$i)
                                <flux:callout icon="exclamation-triangle" color="red">
                                    <flux:callout.text>{{ $message }}</flux:callout.text>
                                </flux:callout>
                            @enderror

                            <div class="field-row grid gap-3 md:grid-cols-2">
                                <flux:input wire:model="form.lines.{{ $i }}.item_name" label="Item" class:input="font-semibold"
                                    placeholder="e.g. ELECTRIC FAN" aria-required="true" />
                                <flux:input wire:model="form.lines.{{ $i }}.item_type" label="Type / description"
                                    placeholder="e.g. Industrial, Ground Type" />
                            </div>

                            <div class="field-row grid gap-3 sm:grid-cols-3">
                                <flux:input wire:model="form.lines.{{ $i }}.brand" label="Brand" />
                                <flux:input wire:model="form.lines.{{ $i }}.model" label="Model" />
                                <flux:input wire:model="form.lines.{{ $i }}.serial_number" label="Serial No." class:input="font-mono" />
                            </div>

                            <div class="field-row grid gap-3 sm:grid-cols-2 {{ $isIcs ? 'lg:grid-cols-6' : 'lg:grid-cols-5' }}">
                                <flux:input wire:model.live.debounce.400ms="form.lines.{{ $i }}.quantity" type="number" min="1"
                                    label="Quantity" :readonly="$fromIssuance" :icon:trailing="$fromIssuance ? 'lock-closed' : null" :aria-required="! $fromIssuance ? 'true' : null" />
                                <flux:input wire:model="form.lines.{{ $i }}.unit" label="Unit" placeholder="unit"
                                    :readonly="$fromIssuance" :icon:trailing="$fromIssuance ? 'lock-closed' : null" :aria-required="! $fromIssuance ? 'true' : null" />

                                <flux:field>
                                    <flux:label>Unit cost</flux:label>
                                    <flux:input.group>
                                        <flux:input.group.prefix>₱</flux:input.group.prefix>
                                        <flux:input wire:model.live.debounce.400ms="form.lines.{{ $i }}.unit_cost" inputmode="decimal"
                                            placeholder="0.00" :readonly="$fromIssuance" :icon:trailing="$fromIssuance ? 'lock-closed' : null" :aria-required="! $fromIssuance ? 'true' : null" />
                                    </flux:input.group>
                                    <flux:error name="form.lines.{{ $i }}.unit_cost" />
                                </flux:field>

                                @if ($propertyNumberLead !== '')
                                    <flux:field>
                                        <flux:label>{{ $isIcs ? 'Inventory Item No.' : 'Property No.' }}</flux:label>
                                        <flux:input.group>
                                            <flux:input.group.prefix class="font-mono">{{ $propertyNumberLead }}</flux:input.group.prefix>
                                            <flux:input wire:model="form.lines.{{ $i }}.property_number" class:input="font-mono"
                                                placeholder="{{ $propertyNumberExample }}" aria-required="true" />
                                        </flux:input.group>
                                        <flux:error name="form.lines.{{ $i }}.property_number" />
                                    </flux:field>
                                @else
                                    <flux:input wire:model="form.lines.{{ $i }}.property_number"
                                        label="{{ $isIcs ? 'Inventory Item No.' : 'Property No.' }}" class:input="font-mono"
                                        placeholder="{{ $propertyNumberExample }}" aria-required="true" />
                                @endif

                                @if ($isIcs)
                                    <flux:input wire:model="form.lines.{{ $i }}.estimated_useful_life_years" type="number" min="1"
                                        label="Useful life (years)" aria-required="true" />
                                @endif

                                <x-date-picker wire:model="form.lines.{{ $i }}.date_acquired" label="Date acquired" clearable required />
                            </div>
                        </div>
                    @endforeach

                    @unless ($finalized)
                        <flux:button size="sm" variant="filled" icon="plus" wire:click="addLine" data-edits>Add line</flux:button>
                    @endunless
                </div>

                {{-- Finalized: correction reason and status --}}
                @if ($finalized)
                    <flux:separator variant="subtle" />

                    <flux:field>
                        <x-field-label label="Reason for this correction"
                            hint="Needed to save changes to a finalized document. Written to the audit log." />
                        <flux:textarea wire:model="form.change_reason" rows="2" aria-required="true" />
                        <flux:error name="form.change_reason" />
                    </flux:field>

                    @if ($this->statusOptions !== [])
                        <flux:fieldset x-data="{ status: '', reason: '', busy: false }"
                            class="rounded-lg border border-zinc-200 p-4 dark:border-white/10">
                            <flux:legend>Change status</flux:legend>
                            <flux:description>Mark the property returned, transferred, renewed or disposed. The reason is logged.</flux:description>

                            <div class="field-row mt-3 grid gap-3 md:grid-cols-[14rem_minmax(0,1fr)_auto]">
                                <flux:select x-model="status" label="New status" aria-required="true">
                                    <flux:select.option value="">Choose...</flux:select.option>
                                    @foreach ($this->statusOptions as $value => $label)
                                        <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                                    @endforeach
                                </flux:select>

                                <flux:input x-model="reason" label="Reason" placeholder="At least 5 characters" aria-required="true" />

                                <flux:button variant="filled" icon="arrow-path" class="md:col-start-3 md:-mt-1 md:[grid-row:2]!"
                                    loading wire:target="changeStatus"
                                    x-bind:disabled="busy || status === '' || reason.trim().length < 5"
                                    x-on:click="busy = true; $wire.changeStatus(status, reason).finally(() => busy = false)">
                                    Change status
                                </flux:button>
                            </div>

                            <flux:error name="form.status" />
                        </flux:fieldset>
                    @endif
                @endif

                <flux:separator variant="subtle" />

                {{-- Footer --}}
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        @if ($document && ! $finalized)
                            <flux:button variant="ghost" icon="trash" class="text-red-500 hover:text-red-600"
                                x-on:click="$dispatch('confirm-action', {
                                    title: @js('Delete this draft '.$typeLabel.'?'),
                                    message: 'Its issued units go back to waiting for a document.',
                                    confirmLabel: 'Delete draft',
                                    cancelLabel: 'Keep draft',
                                    destructive: true,
                                    run: () => $wire.deleteDraft(),
                                })">
                                Delete draft
                            </flux:button>
                        @endif

                        @if ($finalized && filled($document?->document_number))
                            <flux:button variant="ghost" icon="printer" target="_blank"
                                :href="route('property-management.documents.pdf', $document)">
                                Print
                            </flux:button>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div wire:dirty>
                            <flux:badge size="sm" color="amber" icon="pencil-square">Unsaved changes</flux:badge>
                        </div>
                        <flux:button variant="ghost" x-on:click="tryClose()">{{ $finalized ? 'Close' : 'Cancel' }}</flux:button>

                        @if ($finalized)
                            <flux:button variant="primary" icon="check" wire:click="save">Save correction</flux:button>
                        @else
                            <flux:button variant="filled" wire:click="save">Save draft</flux:button>
                            <flux:modal.trigger name="confirm-finalize-document">
                                <flux:button variant="primary" icon="lock-closed">Finalize</flux:button>
                            </flux:modal.trigger>
                        @endif
                    </div>
                </div>
            </div>
        @endif
        </div>
        </div>
    </flux:modal>

    {{-- Finalize confirmation (opens on top of the editor) --}}
    <flux:modal name="confirm-finalize-document" class="w-[520px] max-w-[95vw]">
        @if ($form->type !== '')
            @php
                $isIcs = $form->type === \App\Enums\PropertyDocumentType::Ics->value;
                $tagging = \App\Support\PropertySettings::icsTagging();
            @endphp

            <div class="space-y-6">
                <div class="pr-8">
                    <flux:heading size="lg" level="2">Finalize this {{ $isIcs ? 'ICS' : 'PAR' }}?</flux:heading>
                    <flux:text class="mt-1">The document becomes the active custody record.</flux:text>
                </div>

                <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600 dark:text-zinc-300">
                    <li>Lines can no longer be added or removed.</li>
                    <li>Any later correction needs a reason and is written to the audit log.</li>
                    <li>Status becomes Active, and renewal falls due {{ \App\Support\PropertySettings::renewalYears() }} years after the document date.</li>
                    <li>
                        @if (! $isIcs)
                            Every line gets a property tag in the print queue.
                        @else
                            Property tags: {{ $tagging->label() }}.
                        @endif
                    </li>
                </ul>

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">Go back</flux:button>
                    </flux:modal.close>

                    <flux:button variant="primary" icon="lock-closed" wire:click="finalize"
                        x-on:click="$flux.modal('confirm-finalize-document').close()">
                        Finalize
                    </flux:button>
                </div>
            </div>
        @endif
    </flux:modal>
</div>
