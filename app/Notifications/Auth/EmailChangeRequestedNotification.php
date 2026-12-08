<?php

namespace App\Notifications\Auth;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Sent to the still-current address when a verified user asks to change it (spec 000, AC-33).
 */
class EmailChangeRequestedNotification extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public string $newEmail)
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
            ->subject('Richiesta di cambio email per '.config('app.name'))
            ->greeting('Ciao!')
            ->line('Abbiamo ricevuto una richiesta per cambiare l\'indirizzo email del tuo account '.config('app.name').' in: '.$this->newEmail)
            ->line('Il cambio avviene solo dopo la conferma con il codice inviato al nuovo indirizzo. Fino ad allora puoi continuare ad accedere con questo indirizzo.')
            ->line('Se non sei stato tu, cambia subito la password.')
            ->salutation('Il team di '.config('app.name'));
    }
}
