{{--
resources/views/components/confirm-dialog.blade.php

The one shared confirmation dialog (replaces wire:confirm). Placed once in the staff layout; it stacks over any open modal.
Open it from any Livewire view with a browser event. The record name goes in as data and is shown with x-text,
never as HTML:

<flux:button x-on:click="$dispatch('confirm-action', {
        title: 'Delete this supplier?',
        message: {{ \Illuminate\Support\Js::from($supplier->name.' will be removed. This cannot be undone.') }},
        confirmLabel: 'Delete supplier',
        destructive: true,
        run: () => $wire.delete({{ \Illuminate\Support\Js::from($supplier->id) }}),
    })">Delete</flux:button>

Detail keys: title, message, confirmLabel, cancelLabel (default "Cancel"), destructive (focuses Cancel first), focusCancel (same,
for a permanent but not destructive action), opener (where to return focus if the trigger lost it), run (callback).
Focus goes back to the button that opened it. See resources/js/app.js (confirmDialog).
--}}
<div x-data="confirmDialog" x-on:confirm-action.window="show($event.detail)">
    <flux:modal name="confirm-action" class="w-[480px] max-w-[95vw]" :closable="false" x-on:close="restoreFocus()">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" level="2"><span x-text="d.title"></span></flux:heading>
                <flux:text class="mt-2"><span x-text="d.message"></span></flux:text>
            </div>

            <div class="flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                <flux:button data-confirm-cancel x-on:click="cancel()"><span x-text="d.cancelLabel"></span></flux:button>
                <flux:button data-confirm-destructive x-show="d.destructive" variant="danger" x-on:click="confirm()"><span x-text="d.confirmLabel"></span></flux:button>
                <flux:button data-confirm-primary x-show="! d.destructive" variant="primary" x-on:click="confirm()"><span x-text="d.confirmLabel"></span></flux:button>
            </div>
        </div>
    </flux:modal>
</div>
