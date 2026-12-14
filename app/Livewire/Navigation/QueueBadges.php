<?php

namespace App\Livewire\Navigation;

use App\Models\Requisitions;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The count beside a sidebar link: requests waiting for a decision
 * (queue="approvals") or for release (queue="issuances"). The sidebar is
 * persisted across page visits, so it refreshes on the workflow events (and
 * the view polls for changes made by other people).
 *
 * Deferred, so the page shell runs no count query; both badges load in one
 * request straight after paint.
 *
 * @property-read int $count
 */
#[Defer(isolate: false)]
class QueueBadges extends Component
{
    #[Locked]
    public string $queue = 'approvals';

    #[Computed]
    public function count(): int
    {
        return match ($this->queue) {
            'approvals' => Requisitions::query()->pendingApproval()->count(),
            'issuances' => Requisitions::query()->releasable()->count(),
            default => 0,
        };
    }

    #[On('request-submitted')]
    #[On('request-reviewed')]
    #[On('request-cancelled')]
    #[On('stock-issued')]
    #[On('requisition-closed')]
    public function refreshCount(): void
    {
        unset($this->count);
    }

    /** Same root element as the view, shown until the deferred load returns. */
    public function placeholder(): string
    {
        return '<div hidden></div>';
    }

    public function render(): View
    {
        return view('livewire.navigation.queue-badges');
    }
}
