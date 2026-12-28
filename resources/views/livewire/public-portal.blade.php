<div class="mx-auto w-full max-w-4xl space-y-6 px-4 py-8 sm:px-6 lg:py-12">
    <div class="text-center">
        <flux:heading size="xl" level="1">{{ __('Supply Requests') }}</flux:heading>
        <flux:text class="mt-2">
            {{ __('Request items from inventory, or check on a request you already sent.') }}
        </flux:text>
        {{-- Replays the guest spotlight tour. The tour only highlights; it never types into or submits the form. --}}
        <flux:button variant="subtle" size="sm" icon="play-circle" class="mt-3"
            x-on:click="$dispatch('portal-tour-start')" data-tour="portal.tour-link" data-test="portal-tour-link">
            {{ __('Show me how') }}
        </flux:button>
    </div>

    {{-- Tabs (free Flux has no tabs component, so a button group switches them) --}}
    <div class="flex justify-center">
        <flux:button.group data-tour="portal.tabs">
            <flux:button icon="clipboard-document-list" wire:click="$set('tab', 'request')"
                :variant="$tab === 'request' ? 'primary' : 'filled'" aria-controls="tab-request"
                :aria-pressed="$tab === 'request' ? 'true' : 'false'">
                {{ __('Submit a request') }}
            </flux:button>
            <flux:button icon="magnifying-glass" wire:click="$set('tab', 'track')"
                :variant="$tab === 'track' ? 'primary' : 'filled'" aria-controls="tab-track"
                :aria-pressed="$tab === 'track' ? 'true' : 'false'" data-tour="portal.tab-track">
                {{ __('Track a request') }}
            </flux:button>
        </flux:button.group>
    </div>

    {{-- Both tabs stay mounted so switching back and forth keeps what was typed --}}
    <div id="tab-request" @class(['hidden' => $tab !== 'request'])>
        <livewire:portal.request-form />
    </div>

    <div id="tab-track" @class(['hidden' => $tab !== 'track'])>
        <livewire:portal.track-request />
    </div>

    {{-- Guest spotlight tour: runs once per browser (localStorage 'portal-tour-done'), static copy only. --}}
    <div class="hidden" aria-hidden="true" wire:ignore
        x-data="onboardingTour(@js([
            'storageKey' => 'portal-tour-done',
            'doneText' => 'Got it',
            'steps' => [
                ['anchor' => 'portal.tabs', 'title' => 'Welcome', 'description' => 'Use this page to ask the supply office for items, then follow your request until it is released. No account is needed.', 'side' => 'bottom', 'align' => 'center'],
                ['anchor' => 'portal.requester', 'title' => 'Who is asking', 'description' => 'Enter your name and your immediate supervisor. Add an email if you want status updates.'],
                ['anchor' => 'portal.designation', 'title' => 'Your requesting area', 'description' => 'Search for your department or section. Sections are grouped under their department.'],
                ['anchor' => 'portal.items', 'title' => 'What you need', 'description' => 'Pick an item and the quantity. The list shows how much is currently available.', 'side' => 'top'],
                ['anchor' => 'portal.add-item', 'title' => 'More than one item', 'description' => 'Add as many lines as you need in a single request.', 'side' => 'left'],
                ['anchor' => 'portal.submit', 'title' => 'Review, then submit', 'description' => 'You get to check everything before sending. After you submit, save the tracking number shown.', 'side' => 'top', 'align' => 'end'],
                ['anchor' => 'portal.tab-track', 'title' => 'Track your request', 'description' => 'Come back here with your tracking number to see whether it was approved and released.', 'side' => 'bottom', 'align' => 'end'],
                ['anchor' => 'portal.tour-link', 'title' => 'Need a refresher?', 'description' => 'Replay this walkthrough any time from here.', 'side' => 'bottom', 'align' => 'center'],
            ],
        ]))"
        x-on:portal-tour-start.window="start()"></div>
</div>
