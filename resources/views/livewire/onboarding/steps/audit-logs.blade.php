{{-- Replica of livewire/monitoring/audit-logs.blade.php, fed by $demo. Read-only: no Livewire actions.
     The changes toggle is client-side only (Alpine), like on the real page. --}}
@php
    $display = function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            return json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '';
        }

        return (string) $value;
    };

    $logs = $demo['logs'] ?? [];
    $firstWithChanges = collect($logs)->search(fn ($log) => ! empty($log['changes']));
@endphp

<flux:card variant="default" x-data="{ expanded: @js($firstWithChanges === false ? [] : [$firstWithChanges => true]) }">
    <div class="mb-4 flex flex-col gap-4 md:flex-row md:items-center md:justify-between">
        <div>
            <flux:heading size="xl" level="2">Audit Logs</flux:heading>
            <flux:text class="mt-1">
                Who changed what and when, with the reason and the old and new values. Covers ICS, PAR and RIS records.
            </flux:text>
        </div>

        <flux:button size="sm" icon="arrow-down-tray" icon:trailing="chevron-down">Export</flux:button>
    </div>

    {{-- Filters --}}
    <div class="mb-4 space-y-2" data-tour="audit-logs.filters">
        <div class="flex flex-col gap-2 md:flex-row md:items-center">
            <div class="md:flex-1">
                <flux:input aria-label="Search audit log" icon="magnifying-glass" size="sm" placeholder="Search user, document / property / RIS no., reason" />
            </div>

            <flux:select size="sm" class="md:w-44" aria-label="Action">
                <flux:select.option value="">All actions</flux:select.option>
                @foreach ($demo['action_options'] ?? [] as $label)
                    <flux:select.option value="{{ $loop->index }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>

            <flux:select size="sm" class="md:w-36" aria-label="Record type">
                <flux:select.option value="">All records</flux:select.option>
                @foreach ($demo['type_options'] ?? [] as $label)
                    <flux:select.option value="{{ $loop->index }}">{{ $label }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>

        <div class="flex flex-col gap-2 md:flex-row md:items-center">
            <x-date-picker size="sm" aria-label="From" placeholder="From" clearable class="md:w-44" />
            <x-date-picker size="sm" aria-label="To" placeholder="To" clearable align="end" class="md:w-44" />

            <flux:select size="sm" class="md:w-48" aria-label="User">
                <flux:select.option value="">All users</flux:select.option>
                @foreach ($demo['users'] ?? [] as $name)
                    <flux:select.option value="{{ $loop->index }}">{{ $name }}</flux:select.option>
                @endforeach
            </flux:select>
        </div>
    </div>

    <flux:table data-tour="audit-logs.table">
        <flux:table.columns>
            <flux:table.column sortable>When</flux:table.column>
            <flux:table.column sortable>User</flux:table.column>
            <flux:table.column sortable>Action</flux:table.column>
            <flux:table.column>Record</flux:table.column>
            <flux:table.column>Reason</flux:table.column>
            <flux:table.column align="end">Changes</flux:table.column>
        </flux:table.columns>

        <flux:table.rows>
            @foreach ($logs as $index => $log)
                @php $changes = $log['changes'] ?? []; @endphp

                <flux:table.row :key="'demo-log-'.$index">
                    <flux:table.cell class="whitespace-nowrap">
                        {{ $log['date'] ?? '' }}
                        <flux:text size="sm">{{ $log['time'] ?? '' }}</flux:text>
                    </flux:table.cell>

                    <flux:table.cell>{{ $log['user'] ?? 'System' }}</flux:table.cell>

                    <flux:table.cell :data-tour="$loop->first ? 'audit-logs.action' : null">
                        @if (! empty($log['action_label']))
                            <flux:badge size="sm" :color="$log['action_color'] ?? 'zinc'">{{ $log['action_label'] }}</flux:badge>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell variant="strong" class="max-w-72">
                        <span class="block truncate" title="{{ $log['record'] ?? '' }}">{{ $log['record'] ?? '' }}</span>
                    </flux:table.cell>

                    <flux:table.cell class="max-w-72" :data-tour="$loop->first ? 'audit-logs.reason' : null">
                        @if (filled($log['reason'] ?? null))
                            <flux:text class="line-clamp-2" :title="$log['reason']">{{ $log['reason'] }}</flux:text>
                        @else
                            <flux:text inline>—</flux:text>
                        @endif
                    </flux:table.cell>

                    <flux:table.cell align="end" :data-tour="$index === $firstWithChanges ? 'audit-logs.changes' : null">
                        @if ($changes !== [])
                            <flux:button size="xs" variant="ghost"
                                x-on:click="expanded[{{ $index }}] = ! expanded[{{ $index }}]"
                                x-bind:aria-expanded="!! expanded[{{ $index }}]"
                                aria-controls="demo-log-changes-{{ $index }}">
                                {{ count($changes) }} {{ Str::plural('field', count($changes)) }}
                                <flux:icon name="chevron-down" variant="micro" class="transition-transform"
                                    x-bind:class="expanded[{{ $index }}] && 'rotate-180'" />
                            </flux:button>
                        @else
                            <flux:text inline size="sm">—</flux:text>
                        @endif
                    </flux:table.cell>
                </flux:table.row>

                @if ($changes !== [])
                    <flux:table.row :key="'demo-log-changes-'.$index" id="demo-log-changes-{{ $index }}"
                        x-cloak x-show="expanded[{{ $index }}]">
                        <flux:table.cell colspan="6" class="bg-zinc-50 dark:bg-white/5">
                            <div class="overflow-x-auto">
                                <table class="w-full text-sm">
                                    <thead>
                                        <tr class="text-start text-zinc-500 dark:text-zinc-400">
                                            <th class="w-48 py-1 pe-4 text-start font-medium">Field</th>
                                            <th class="py-1 pe-4 text-start font-medium">Old</th>
                                            <th class="py-1 text-start font-medium">New</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($changes as $field => $pair)
                                            @php [$old, $new] = array_pad(array_values((array) $pair), 2, null); @endphp
                                            <tr class="border-t border-zinc-200 dark:border-white/10">
                                                <td class="py-1 pe-4 font-mono text-xs text-zinc-600 dark:text-zinc-300">{{ $field }}</td>
                                                <td class="py-1 pe-4 break-all text-zinc-500 line-through decoration-zinc-400 dark:text-zinc-400">{{ $display($old) }}</td>
                                                <td class="py-1 break-all font-medium text-zinc-800 dark:text-white">{{ $display($new) }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </flux:table.cell>
                    </flux:table.row>
                @endif
            @endforeach
        </flux:table.rows>
    </flux:table>
</flux:card>

<x-onboarding.tour-steps :step="$stepEnum" :steps="[
    ['anchor' => 'audit-logs.table', 'title' => 'An append-only trail', 'description' => 'Every change to ICS, PAR and RIS records lands here with who made it and when. Entries can never be edited or deleted, so the history is always complete.', 'side' => 'top'],
    ['anchor' => 'audit-logs.action', 'title' => 'What happened', 'description' => 'The action shows whether a record was created, updated, finalized, had its status changed or was deleted.'],
    ['anchor' => 'audit-logs.reason', 'title' => 'Why it changed', 'description' => 'Changes to a finalized document, and RIS numbers that break the usual pattern, must give a reason. It is recorded here next to the change.'],
    ['anchor' => 'audit-logs.changes', 'title' => 'Old and new values', 'description' => 'Open the field count to see each field that changed, with its old value struck through and the new value beside it.', 'side' => 'left'],
    ['anchor' => 'audit-logs.filters', 'title' => 'Find an entry', 'description' => 'Search by user, document, property or RIS number, or narrow by action, record type, date range or user.', 'side' => 'bottom'],
]" />
