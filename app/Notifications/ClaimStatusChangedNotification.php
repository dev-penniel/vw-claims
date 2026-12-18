<?php

namespace App\Notifications;

use App\Enums\ClaimStatus;
use App\Models\Claim;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ClaimStatusChangedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Claim $claim,
        public ClaimStatus $status,
        public ?string $note = null,
    ) {}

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
        $message = match ($this->status) {
            ClaimStatus::UnderReview => 'Your claim '.$this->claim->reference.' is now under review.',
            ClaimStatus::InfoRequested => 'VWSA requested more information on '.$this->claim->reference.'.',
            ClaimStatus::Approved => 'Your claim '.$this->claim->reference.' was approved.',
            ClaimStatus::Rejected => 'Your claim '.$this->claim->reference.' was not approved.',
            ClaimStatus::Paid => 'Your reimbursement for '.$this->claim->reference.' has been paid.',
            default => 'Your claim '.$this->claim->reference.' was updated.',
        };

        return [
            'claim_id' => $this->claim->id,
            'reference' => $this->claim->reference,
            'title' => $this->status->label(),
            'message' => $message,
            'note' => $this->note,
            'url' => route('portal.claims.show', $this->claim),
            'tone' => $this->status->tone(),
            'kind' => 'claim_status',
        ];
    }
}
