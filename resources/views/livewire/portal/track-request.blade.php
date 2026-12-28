<div class="space-y-6">
    <flux:card>
        <form wire:submit="lookup" class="space-y-4">
            <div>
                <flux:heading size="lg">{{ __('Track a request') }}</flux:heading>
                <flux:text class="mt-1">{{ __('Enter the tracking number you received when you submitted your request.') }}</flux:text>
            </div>

            <div class="flex flex-col gap-2 sm:flex-row sm:items-start">
                <div class="flex-1" data-tour="portal.tracking">
                    <flux:input wire:model="code" :placeholder="__('e.g. TRK-7F3K9Q2M')" icon="hashtag"
                        class="font-mono uppercase" :aria-label="__('Tracking number')" aria-required="true" />
                </div>
                <flux:button type="submit" variant="primary" icon="magnifying-glass">{{ __('Track') }}</flux:button>
            </div>
        </form>
    </flux:card>

    {{-- Always present, so screen readers hear the lookup result when it arrives --}}
    <div role="status" class="sr-only">
        @if ($searched)
            @if ($found = $this->requisition)
                {{ __('Request :code found: :status.', [
                    'code' => $found->tracking_code,
                    'status' => $found->closed_at && $found->stockIssuances->isEmpty() ? __('Closed') : $found->status?->label(),
                ]) }}
            @else
                {{ __('No request found for that tracking number') }}
            @endif
        @endif
    </div>

    @if ($searched && ! $this->requisition)
        <flux:callout wire:key="track-not-found" wire:transition icon="question-mark-circle" variant="secondary">
            <flux:callout.heading>{{ __('No request found for that tracking number') }}</flux:callout.heading>
            <flux:callout.text>{{ __('Check the number and try again.') }}</flux:callout.text>
        </flux:callout>
    @endif

    @if ($request = $this->requisition)
        <flux:card wire:key="track-result-{{ $request->id }}" wire:transition class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <flux:heading size="lg" class="font-mono">{{ $request->tracking_code }}</flux:heading>
                    <flux:text class="mt-1">
                        {{ __('Submitted :date', ['date' => $request->submitted_at?->format('M d, Y h:i A')]) }}
                    </flux:text>
                </div>

                @if ($request->closed_at && $request->stockIssuances->isEmpty())
                    <flux:badge color="zinc" data-test="tracking-status">{{ __('Closed') }}</flux:badge>
                @elseif ($request->status)
                    <flux:badge :color="$request->status->color()" data-test="tracking-status">{{ $request->status->label() }}</flux:badge>
                @endif
            </div>

            <dl class="grid gap-4 sm:grid-cols-3">
                <div>
                    <flux:text size="sm">{{ __('Requested by') }}</flux:text>
                    <flux:text variant="strong">{{ $request->requester_name }}</flux:text>
                </div>
                <div class="sm:col-span-2">
                    <flux:text size="sm">{{ __('Requesting area') }}</flux:text>
                    <flux:text variant="strong">{{ $request->designation ?? '—' }}</flux:text>
                </div>
            </dl>

            {{-- Progress through the stages --}}
            @php
                $status = $request->status;
                $decision = $request->latestApproval;
                $lastIssuance = $request->stockIssuances->sortByDesc('released_at')->first();
                $closed = $request->closed_at !== null;

                $decisionStep = match (true) {
                    $status === \App\Enums\RequisitionStatus::Cancelled => [__('Cancelled'), 'cancelled', $request->cancelled_at],
                    $status === \App\Enums\RequisitionStatus::Rejected => [__('Rejected'), 'rejected', $decision?->decided_at],
                    (bool) $decision => [$decision->decision->label(), 'done', $decision->decided_at],
                    default => [__('Awaiting approval'), 'pending', null],
                };

                // A request closed with balance is stored as Issued, so check the closure first.
                $releaseStep = match (true) {
                    $closed && ! $lastIssuance => [__('Closed'), 'cancelled', $request->closed_at],
                    $closed => [__('Closed with balance'), 'partial', $lastIssuance?->released_at],
                    $status === \App\Enums\RequisitionStatus::PartiallyIssued => [__('Partly released'), 'partial', $lastIssuance?->released_at],
                    $status === \App\Enums\RequisitionStatus::Issued => [__('Released'), 'done', $lastIssuance?->released_at],
                    default => [__('Released'), 'pending', null],
                };

                $steps = [
                    'submitted' => [__('Submitted'), 'done', $request->submitted_at],
                    'decision' => $decisionStep,
                    'release' => $releaseStep,
                ];

                $nextStep = $closed
                    ? __('This request is closed. The remaining items will not be released.')
                    : match ($status) {
                        \App\Enums\RequisitionStatus::Pending => __('Waiting for the supply office to review your request.'),
                        \App\Enums\RequisitionStatus::Approved => __('Approved. Waiting for the supply office to release your items.'),
                        \App\Enums\RequisitionStatus::PartiallyIssued => __('Some items have been released. The rest are waiting for release.'),
                        \App\Enums\RequisitionStatus::Issued => __('All approved items have been released.'),
                        \App\Enums\RequisitionStatus::Rejected => $decision?->remarks
                            ? __('This request was not approved. See the approver remarks or submit a new request.')
                            : __('This request was not approved. Submit a new request if you still need the items.'),
                        \App\Enums\RequisitionStatus::Cancelled => __('This request was cancelled. Submit a new request if you still need the items.'),
                        default => null,
                    };
            @endphp

            <div class="space-y-3">
                <ol class="grid gap-3 sm:grid-cols-3">
                    @foreach ($steps as $key => [$label, $state, $date])
                        <li class="flex items-start gap-2" data-test="tracking-step" data-step="{{ $key }}" data-state="{{ $state }}">
                            @switch($state)
                                @case('done')
                                    <flux:icon.check-circle variant="mini" class="mt-0.5 size-5 shrink-0 text-(--color-accent-content)" />
                                    @break
                                @case('partial')
                                    <flux:icon.minus-circle variant="mini" class="mt-0.5 size-5 shrink-0 text-violet-500 dark:text-violet-400" />
                                    @break
                                @case('rejected')
                                    <flux:icon.x-circle variant="mini" class="mt-0.5 size-5 shrink-0 text-red-500 dark:text-red-400" />
                                    @break
                                @case('cancelled')
                                    <flux:icon.no-symbol variant="mini" class="mt-0.5 size-5 shrink-0 {{ $status === \App\Enums\RequisitionStatus::Cancelled ? 'text-rose-500 dark:text-rose-400' : 'text-zinc-400' }}" />
                                    @break
                                @default
                                    <flux:icon.clock variant="mini" class="mt-0.5 size-5 shrink-0 text-zinc-400" />
                            @endswitch
                            <div>
                                <flux:text variant="strong">{{ $label }}</flux:text>
                                @if ($date)
                                    <flux:text size="sm">{{ $date->format('M d, Y h:i A') }}</flux:text>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ol>

                @if ($nextStep)
                    <flux:text data-test="tracking-next-step">{{ $nextStep }}</flux:text>
                @endif
            </div>

            @if ($closed)
                <flux:callout icon="archive-box-x-mark" variant="secondary" data-test="tracking-closed-note">
                    <flux:callout.heading>{{ $lastIssuance ? __('Closed with balance') : __('Closed') }}</flux:callout.heading>
                    <flux:callout.text>{{ $request->close_reason }}</flux:callout.text>
                </flux:callout>
            @endif

            @if ($decision?->remarks)
                <flux:callout icon="chat-bubble-left-ellipsis" variant="secondary">
                    <flux:callout.heading>{{ __('Approver remarks') }}</flux:callout.heading>
                    <flux:callout.text>{{ $decision->remarks }}</flux:callout.text>
                </flux:callout>
            @endif

            <flux:table>
                <flux:table.columns>
                    <flux:table.column>{{ __('Item') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Requested') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Approved') }}</flux:table.column>
                    <flux:table.column align="end">{{ __('Released') }}</flux:table.column>
                </flux:table.columns>

                <flux:table.rows>
                    @foreach ($request->items as $line)
                        <flux:table.row :key="'track-line-'.$line->id">
                            <flux:table.cell variant="strong">
                                {{ $line->inventoryItem?->name ?? '—' }}
                                <flux:text size="sm">{{ $line->inventoryItem?->unit }}</flux:text>
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($line->requested_qty) }}</flux:table.cell>
                            <flux:table.cell align="end">
                                @if ($line->approved_qty === null)
                                    <flux:text inline size="sm">{{ $status === \App\Enums\RequisitionStatus::Pending ? __('Pending') : '—' }}</flux:text>
                                @else
                                    {{ number_format($line->approved_qty) }}
                                @endif
                            </flux:table.cell>
                            <flux:table.cell align="end">{{ number_format($line->released_qty) }}</flux:table.cell>
                        </flux:table.row>
                    @endforeach
                </flux:table.rows>
            </flux:table>
        </flux:card>
    @endif
</div>
