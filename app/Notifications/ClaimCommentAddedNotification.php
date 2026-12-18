<?php

namespace App\Notifications;

use App\Models\Claim;
use App\Models\ClaimComment;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ClaimCommentAddedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public Claim $claim,
        public ClaimComment $comment,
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
        $url = $notifiable->isAdmin()
            ? route('admin.claims.show', $this->claim)
            : route('portal.claims.show', $this->claim);

        return [
            'claim_id' => $this->claim->id,
            'reference' => $this->claim->reference,
            'title' => 'New comment on '.$this->claim->reference,
            'message' => $this->comment->user?->name.': '.str($this->comment->body)->limit(90),
            'url' => $url,
            'tone' => 'neutral',
            'kind' => 'claim_comment',
        ];
    }
}
