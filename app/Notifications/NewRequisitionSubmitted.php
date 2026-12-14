<?php

namespace App\Notifications;

use App\Models\Requisitions;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells opted-in staff that a new request is waiting for review.
 */
class NewRequisitionSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Requisitions $requisition)
    {
        $this->afterCommit();
    }

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $requisition = $this->requisition->loadMissing('items.inventoryItem');

        return (new MailMessage)
            ->subject("New request {$requisition->request_number}")
            ->markdown('mail.new-requisition-submitted', [
                'requisition' => $requisition,
                'reviewUrl' => route('requisitions.index', ['open' => $requisition->id]),
            ]);
    }
}
