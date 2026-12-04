<?php

namespace Modules\Chat\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Chat\Models\Conversation;

class EscalationProposedNotification extends Notification
{
    use Queueable;

    public function __construct(public readonly Conversation $conversation) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'escalation_proposed',
            'conversation_id' => $this->conversation->id,
            'message' => 'Un ambassadeur propose un relais professionnel pour une discussion étudiante.',
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Mina Care : un relais professionnel est proposé')
            ->line('Un ambassadeur propose de vous confier un relais professionnel pour votre discussion.');
    }
}
