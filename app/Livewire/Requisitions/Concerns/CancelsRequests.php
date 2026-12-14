<?php

namespace App\Livewire\Requisitions\Concerns;

use App\Enums\RequisitionStatus;
use App\Models\Requisitions;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Cancelling the signed-in user's own pending request.
 */
trait CancelsRequests
{
    public function cancel(int $id): void
    {
        $cancelled = DB::transaction(function () use ($id) {
            $requisition = Requisitions::query()->lockForUpdate()->find($id);

            if (! $requisition?->isCancellableBy(Auth::user())) {
                return null;
            }

            $requisition->update([
                'status' => RequisitionStatus::Cancelled,
                'cancelled_at' => now(),
            ]);

            return $requisition;
        });

        $this->forgetList();
        unset($this->viewing, $this->opened);

        if (! $cancelled) {
            Flux::toast(
                text: 'Only your own pending requests can be cancelled.',
                heading: 'Cannot cancel',
                variant: 'danger'
            );

            return;
        }

        // Cancelled from its own window: the review panel gives way to the summary.
        if ($this->openId === $cancelled->id) {
            $this->approvalForm->initialize();
            $this->forgetReviewing();
            unset($this->panel, $this->opened, $this->viewing);
        }

        $this->dispatch('request-cancelled');

        Flux::toast(
            text: "Request {$cancelled->request_number} cancelled.",
            heading: 'Cancelled',
            variant: 'success'
        );
    }
}
