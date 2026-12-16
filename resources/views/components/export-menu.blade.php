{{--
    PDF / Excel export menu for a Livewire page that uses the ExportsTables concern
    (checkExport(), exportPdf() and exportXlsx()). Extra attributes (e.g. data-tour)
    go on the trigger button.

    Each click first asks the server how many rows the export would hold. Over the
    page's limit, nothing is generated and a modal asks the user to narrow the
    filters; otherwise the download starts. The server enforces the limit again.
--}}
@props(['disabled' => false])

<div
    x-data="{
        blocked: { rows: 0, limit: 0, format: '' },
        async exportAs(format) {
            const check = await $wire.checkExport(format);

            if (! check.allowed) {
                this.blocked = check;
                $flux.modal('export-limit').show();

                return;
            }

            format === 'pdf' ? await $wire.exportPdf() : await $wire.exportXlsx();
        },
    }"
>
    <flux:dropdown align="end">
        {{-- `loading` shows the spinner; the target is set by hand because the clicks are on the menu items. --}}
        <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down" :disabled="$disabled" :loading="true"
            wire:target="checkExport,exportPdf,exportXlsx" :attributes="$attributes">
            Export
        </flux:button>

        <flux:menu>
            <flux:menu.item icon="document-text" x-on:click="exportAs('pdf')">PDF</flux:menu.item>
            <flux:menu.item icon="table-cells" x-on:click="exportAs('xlsx')">Excel (.xlsx)</flux:menu.item>
        </flux:menu>
    </flux:dropdown>

    <flux:modal name="export-limit" class="md:w-96">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg" level="2">Too many rows to export</flux:heading>
                <flux:text class="mt-2">
                    This <span x-text="blocked.format"></span> export would have
                    <span class="font-medium" x-text="blocked.rows.toLocaleString()"></span> rows, and the limit for this page is
                    <span class="font-medium" x-text="blocked.limit.toLocaleString()"></span>.
                    Narrow the date range or filters, then export again.
                </flux:text>
            </div>

            <div class="flex justify-end">
                <flux:modal.close>
                    <flux:button variant="primary">OK</flux:button>
                </flux:modal.close>
            </div>
        </div>
    </flux:modal>
</div>
