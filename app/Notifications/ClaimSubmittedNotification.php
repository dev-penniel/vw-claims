<?php

namespace App\Notifications;

use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ClaimSubmittedNotification extends Notification
{
    use Queueable;

    public function __construct(public Claim $claim) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'claim_id' => $this->claim->id,
            'reference' => $this->claim->reference,
            'title' => 'New claim submitted',
            'message' => $this->claim->dealership->name.' submitted '.$this->claim->reference.' for review.',
            'url' => route('admin.claims.show', $this->claim),
            'tone' => 'blue',
            'kind' => 'claim_submitted',
        ];
    }
}
