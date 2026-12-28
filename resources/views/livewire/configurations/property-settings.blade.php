<section class="w-full">
    @include('partials.configuration-heading', ['title' => __('Property Settings'), 'subtitle' => __('Entity details, classification thresholds and numbering rules for RIS, ICS and PAR forms')])

    <x-configurations.layout>

        <form wire:submit="save" class="max-w-2xl space-y-8">

            {{-- Entity --}}
            <flux:fieldset>
                <flux:legend>Entity</flux:legend>
                <flux:description>Printed on the letterhead of every property form.</flux:description>

                <div class="mt-4 space-y-4">
                    <flux:input wire:model="form.entity_name" label="Entity Name" required />

                    <flux:textarea wire:model="form.entity_address" label="Entity Address" rows="2" required />
                </div>
            </flux:fieldset>

            <flux:separator variant="subtle" />

            {{-- Classification --}}
            <flux:fieldset>
                <flux:legend>Classification Thresholds</flux:legend>
                <flux:description>
                    Unit cost decides the class: SPLV up to the SPLV threshold, PPE from the PPE threshold up,
                    and SPHV in between.
                </flux:description>

                <div class="field-row mt-4 grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <x-field-label label="SPLV Threshold"
                            hint="Unit cost at or below this is SPLV." />
                        <flux:input.group>
                            <flux:input.group.prefix>₱</flux:input.group.prefix>
                            <flux:input wire:model="form.splv_threshold" inputmode="decimal" placeholder="5000.00"
                                required />
                        </flux:input.group>
                        <flux:error name="form.splv_threshold" />
                    </flux:field>

                    <flux:field>
                        <x-field-label label="PPE Threshold"
                            hint="Unit cost at or above this is PPE." />
                        <flux:input.group>
                            <flux:input.group.prefix>₱</flux:input.group.prefix>
                            <flux:input wire:model="form.ppe_threshold" inputmode="decimal" placeholder="50000.00"
                                required />
                        </flux:input.group>
                        <flux:error name="form.ppe_threshold" />
                    </flux:field>
                </div>
            </flux:fieldset>

            <flux:separator variant="subtle" />

            {{-- Documents --}}
            <flux:fieldset>
                <flux:legend>Documents and Tags</flux:legend>

                <div class="field-row mt-4 grid gap-4 sm:grid-cols-2">
                    <flux:field>
                        <x-field-label label="ICS Tagging"
                            hint="Which ICS items get a property tag. PAR items are always tagged." />
                        <flux:select wire:model="form.ics_tagging" aria-required="true">
                            @foreach ($this->icsTaggingOptions as $value => $label)
                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="form.ics_tagging" />
                    </flux:field>

                    <flux:field>
                        <x-field-label label="Paper Size"
                            hint="Used for RIS, ICS and PAR printouts." />
                        <flux:select wire:model="form.paper_size" aria-required="true">
                            @foreach ($this->paperSizeOptions as $value => $label)
                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="form.paper_size" />
                    </flux:field>

                    <flux:field class="sm:col-span-2">
                        <x-field-label label="Renewal Period (Years)"
                            hint="ICS and PAR are due for renewal this long after the document date." />
                        <flux:input wire:model="form.renewal_years" type="number" min="1" max="50" class="sm:max-w-xs" required />
                        <flux:error name="form.renewal_years" />
                    </flux:field>

                    <flux:field variant="inline" class="sm:col-span-2">
                        <flux:switch wire:model="form.tag_qr" />
                        <x-field-label label="QR code on property tags"
                            hint="Temporary: adds a box with a QR code of the Inventory Item No. / Property No. inside each tag. The field rows print narrower to make room." />
                        <flux:error name="form.tag_qr" />
                    </flux:field>
                </div>
            </flux:fieldset>

            <flux:separator variant="subtle" />

            {{-- Number patterns --}}
            <flux:fieldset>
                <flux:legend>Control Number Patterns</flux:legend>
                <flux:description>
                    Regular expressions without delimiters. A number that doesn't match can still be saved with
                    an override reason.
                </flux:description>

                <div class="mt-4 space-y-4">
                    <flux:field>
                        <x-field-label label="RIS Number"
                            hint="Matches e.g. 26102455" />
                        <flux:input wire:model="form.ris_pattern" class:input="font-mono" required />
                        <flux:error name="form.ris_pattern" />
                    </flux:field>

                    <flux:field>
                        <x-field-label label="ICS Number"
                            hint="Matches e.g. SPLV-2026-10-062" />
                        <flux:input wire:model="form.ics_pattern" class:input="font-mono" required />
                        <flux:error name="form.ics_pattern" />
                    </flux:field>

                    <flux:field>
                        <x-field-label label="PAR Number"
                            hint="Matches e.g. 2026-01-003" />
                        <flux:input wire:model="form.par_pattern" class:input="font-mono" required />
                        <flux:error name="form.par_pattern" />
                    </flux:field>
                </div>
            </flux:fieldset>

            @can('manage-features')
                <flux:separator variant="subtle" />

                {{-- Experimental features --}}
                <flux:fieldset>
                    <flux:legend>Experimental Features</flux:legend>

                    <flux:field variant="inline" class="mt-4">
                        <flux:switch wire:model="form.show_registration_requests" />
                        <x-field-label label="Show Registration Requests to all staff"
                            hint="While this is off, only admins see the Registration Requests page. PMSS can still send requests." />
                        <flux:error name="form.show_registration_requests" />
                    </flux:field>
                </flux:fieldset>
            @endcan

            <div class="flex items-center justify-end gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                <div wire:dirty class="me-auto">
                    <flux:badge size="sm" color="amber" icon="pencil-square">Unsaved changes</flux:badge>
                </div>
                <flux:button type="submit" variant="primary">
                    Save Settings
                </flux:button>
            </div>
        </form>
    </x-configurations.layout>
</section>
