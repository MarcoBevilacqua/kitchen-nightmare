<?php

namespace App\Notifications\Auth;

use App\Models\AuthCode;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class PasswordResetCodeNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $code)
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
        return (new MailMessage)
            ->subject('Il tuo codice per reimpostare la password di '.config('app.name'))
            ->greeting('Ciao!')
            ->line('Il tuo codice per reimpostare la password di '.config('app.name').' e: '.$this->code)
            ->line('Il codice scade tra '.AuthCode::TTL_MINUTES.' minuti. Inseriscilo nell\'app per scegliere una nuova password.')
            ->line('Se non hai richiesto tu questo codice, puoi ignorare questa email.')
            ->salutation('Il team di '.config('app.name'));
    }
}
