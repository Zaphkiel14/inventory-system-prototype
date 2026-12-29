<section class="w-full">
    @include('partials.settings-heading')

    <flux:heading level="2" class="sr-only">{{ __('Profile settings') }}</flux:heading>

    <x-settings.layout :heading="__('Profile')" :subheading="__('Update your name and email address')">
        <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
            <flux:input wire:model="name" :label="__('Name')" type="text" required autofocus autocomplete="name" />

            <div>
                <flux:input wire:model="email" :label="__('Email')" type="email" required autocomplete="email" />

                @if ($this->hasUnverifiedEmail)
                    <div>
                        <flux:text class="mt-4">
                            {{ __('Your email address is unverified.') }}

                            <flux:link class="text-sm cursor-pointer" wire:click.prevent="resendVerificationNotification">
                                {{ __('Click here to re-send the verification email.') }}
                            </flux:link>
                        </flux:text>

                    </div>
                @endif
            </div>

            <flux:field>
                <x-field-label :label="__('Current password')" :badge="__('Required for email change')"
                    :hint="__('Required to change your email.')" />
                <flux:input wire:model="current_password" type="password" autocomplete="current-password" viewable />
                <flux:error name="current_password" />
            </flux:field>

            <flux:field variant="inline">
                <x-field-label :label="__('Email Me Stock Alerts')"
                    :hint="__('Get an email when an item drops to Reorder, Critical or Out of stock, and a weekly list of batches about to expire.')" />
                <flux:switch wire:model="notify_stock_alerts" />
                <flux:error name="notify_stock_alerts" />
            </flux:field>

            <flux:field variant="inline">
                <x-field-label :label="__('New request alerts')"
                    :hint="__('Get an email when a new requisition request is submitted.')" />
                <flux:switch wire:model="notify_new_requests" />
                <flux:error name="notify_new_requests" />
            </flux:field>

            <div class="flex items-center gap-4">
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>

        <flux:separator variant="subtle" class="my-8" />

        <div class="space-y-3">
            <div>
                <flux:heading>{{ __('System walkthrough') }}</flux:heading>
                <flux:text class="mt-1">{{ __('See every module again with demo data. Nothing you do in the walkthrough is saved.') }}</flux:text>
            </div>
            <flux:button icon="academic-cap" wire:click="replayOnboarding" data-test="replay-onboarding-button">
                {{ __('Replay the walkthrough') }}
            </flux:button>
        </div>
    </x-settings.layout>
</section>
