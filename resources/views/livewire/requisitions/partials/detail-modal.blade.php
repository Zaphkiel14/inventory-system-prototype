{{--
The one request window. The header is the same in every state; the panel below
follows the request's status: review (Pending), release (Approved or Partially
Issued) or summary (Issued, Rejected, Cancelled).
--}}
<flux:modal name="request-detail" class="w-[1100px] max-w-[95vw]" wire:close="closeRequest">
    <x-skeleton.modal wire:loading.block wire:target="openRequest" :fields="4" :columns="2" :table="3" label="Loading request…" />

    <div wire:loading.remove wire:target="openRequest">
    @if ($opened = $this->opened)
        @php
            $decision = $opened->latestApproval;
            $risLabel = filled($opened->ris_number) ? 'Print RIS '.$opened->ris_number : 'Print RIS';
        @endphp

        <div class="space-y-6" wire:key="request-detail-{{ $opened->id }}" wire:transition>
            <div class="pr-8">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:heading size="lg" level="2">{{ $opened->request_number }}</flux:heading>
                    <x-requisition-status :requisition="$opened" :released="$opened->items->sum('released_qty')" />
                    <flux:button size="xs" icon="printer" target="_blank" class="sm:ms-auto"
                        :href="route('requisitions.ris', $opened)">
                        {{ $risLabel }}
                    </flux:button>
                </div>

                <flux:text class="mt-1">
                    Submitted by {{ $opened->requester_name }}
                    on {{ $opened->submitted_at?->format('M d, Y h:i A') }}
                    · Tracking no. <span class="font-mono">{{ $opened->tracking_code }}</span>
                </flux:text>
            </div>

            @include('livewire.requisitions.partials.requester-details', ['requisition' => $opened])

            @if ($decision)
                <flux:callout :icon="$decision->decision === \App\Enums\ApprovalDecision::Approved ? 'check-circle' : 'x-circle'"
                    :color="$decision->decision?->color()">
                    <flux:callout.heading>
                        {{ $decision->decision?->label() }} by {{ $decision->decidedBy?->name ?? '—' }}
                        on {{ $decision->decided_at?->format('M d, Y h:i A') }}
                    </flux:callout.heading>
                    @if ($decision->remarks)
                        <flux:callout.text>{{ $decision->remarks }}</flux:callout.text>
                    @endif
                </flux:callout>
            @endif

            @if ($opened->cancelled_at)
                <flux:callout icon="x-circle" variant="secondary">
                    <flux:callout.text>Cancelled on {{ $opened->cancelled_at->format('M d, Y h:i A') }}.</flux:callout.text>
                </flux:callout>
            @endif

            <x-requisition-closed-note :requisition="$opened" />

            {{-- Here, not in the panels: a request that changed stage under an open window swaps panels. --}}
            @foreach (['approvalForm.requisition_id', 'releaseForm.requisition_id'] as $stageError)
                @error($stageError)
                    <flux:callout icon="exclamation-triangle" color="red">
                        <flux:callout.text>{{ $message }}</flux:callout.text>
                    </flux:callout>
                @enderror
            @endforeach

            @if ($this->panel === 'review' && $this->reviewing)
                @include('livewire.requisitions.partials.review-panel')
            @elseif ($this->panel === 'release' && $this->releasing)
                @include('livewire.requisitions.partials.release-panel')
            @elseif ($this->viewing)
                @include('livewire.requisitions.partials.summary-panel')
            @endif

            @include('livewire.requisitions.partials.related-records')

            @if ($opened->isCancellableBy(auth()->user()))
                <div class="flex justify-start">
                    <flux:button variant="ghost" icon="x-mark" class="text-red-600! dark:text-red-400!"
                        x-on:click="$dispatch('confirm-action', {
                            title: 'Cancel this request?',
                            message: {{ \Illuminate\Support\Js::from('Request '.$opened->request_number.' will be cancelled. This cannot be undone.') }},
                            confirmLabel: 'Cancel request',
                            cancelLabel: 'Keep request',
                            destructive: true,
                            run: () => $wire.cancel({{ \Illuminate\Support\Js::from($opened->id) }}),
                        })">
                        Cancel Request
                    </flux:button>
                </div>
            @endif
        </div>
    @endif
    </div>
</flux:modal>
