<?php

namespace Modules\Chat\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Modules\Chat\Models\Conversation;

class EscalationAcceptedNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Conversation $original,
        public readonly Conversation $conversation,
    ) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'escalation_accepted',
            'conversation_id' => $this->conversation->id,
            'original_conversation_id' => $this->original->id,
            'message' => 'Un étudiant a accepté le relais professionnel. La discussion sécurisée est ouverte.',
        ];
    }
}
