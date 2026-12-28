<?php

namespace App\Livewire\Requisitions;

use App\Livewire\Requisitions\Concerns\CancelsRequests;
use App\Livewire\Requisitions\Concerns\ManagesRequestList;
use App\Livewire\Requisitions\Concerns\ReleasesRequests;
use App\Livewire\Requisitions\Concerns\ReviewsRequests;
use App\Livewire\Requisitions\Concerns\SelectsRisForPrint;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Defer;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The one Requisitions page: every request, filtered by status, with a detail
 * window to review, release, close or cancel it.
 *
 * Deferred: the page paints a skeleton first and loads the list in a request
 * fired straight after paint.
 */
#[Defer]
#[Title('Requisitions')]
class RequisitionList extends Component
{
    use CancelsRequests;
    use ManagesRequestList;
    use ReleasesRequests;
    use ReviewsRequests;
    use SelectsRisForPrint;
    use WithPagination;

    public function mount(): void
    {
        $this->sanitizeStatus();
        $this->openFromAddress();
    }

    /**
     * Skeleton shown until the deferred load returns.
     *
     * @param  array<string, mixed>  $params
     */
    public function placeholder(array $params = []): View
    {
        return view('livewire.requisitions.placeholders.requisition-list');
    }

    public function render(): View
    {
        return view('livewire.requisitions.requisition-list');
    }
}
