<flux:card variant="default">

    <div class="mb-4">
        <flux:heading size="xl" level="1">Requisitions</flux:heading>
        <flux:text class="mt-1">
            Review requests, release approved quantities and print the <x-term-tip term="RIS" />.
            <x-term-tip term="How stock is released">Only a release moves stock. Items with an expiry date go out <b>FEFO</b> (first expired, first out). Everything else goes out <b>FIFO</b> (first in, first out).</x-term-tip>
        </flux:text>
    </div>

    {{-- After a release: the release auto-created ICS/PAR drafts for its property units; link to them so they can be finalized --}}
    <div wire:key="property-drafts-callout" wire:ignore x-data="{ drafts: 0, issuanceId: null, opening: false }"
        x-on:stock-issued.window="drafts = Number($event.detail?.propertyDrafts ?? 0); issuanceId = $event.detail?.issuanceId ?? null">
        <div x-cloak x-show="drafts > 0" class="mb-4">
            <flux:callout icon="document-text" color="sky">
                <flux:callout.heading>
                    <span x-text="drafts === 1 ? '1 ICS/PAR draft created' : drafts + ' ICS/PAR drafts created'"></span>
                </flux:callout.heading>
                <flux:callout.text>
                    Fill in the document and property numbers, then finalize to queue the property tags.
                </flux:callout.text>

                <x-slot name="actions">
                    <flux:button size="sm" variant="primary" icon:trailing="arrow-right"
                        loading wire:target="draftPropertyDocuments"
                        x-bind:disabled="opening || ! issuanceId"
                        x-on:click="opening = true; $wire.draftPropertyDocuments(issuanceId).finally(() => opening = false)">
                        Open drafts
                    </flux:button>
                </x-slot>

                <x-slot name="controls">
                    <flux:button icon="x-mark" variant="ghost" size="sm" x-on:click="drafts = 0"
                        aria-label="Dismiss" />
                </x-slot>
            </flux:callout>
        </div>
    </div>

    @include('livewire.requisitions.partials.status-filters')

    <div class="mb-4">
        <flux:input aria-label="Search requests" icon="magnifying-glass" size="sm"
            placeholder="Search requests"
            wire:model.live.debounce.500ms="search" />
    </div>

    @include('livewire.requisitions.partials.list')

    @include('livewire.requisitions.partials.detail-modal')

    @include('livewire.requisitions.partials.close-balance-modal')

    @include('livewire.requisitions.partials.confirm-release-modal')

    @include('livewire.requisitions.partials.confirm-approve-modal')
    @include('livewire.requisitions.partials.confirm-reject-modal')
</flux:card>
