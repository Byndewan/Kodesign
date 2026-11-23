<?php

namespace App\Notifications;

use App\Mail\ClientNotification;
use App\Models\Client;
use Illuminate\Notifications\Notification;

class ClientResetPassword extends Notification
{
    public function __construct(public string $token) {}

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(Client $notifiable): ClientNotification
    {
        $url = route('portal.password.reset', ['token' => $this->token, 'email' => $notifiable->email]);

        return (new ClientNotification(
            'reset',
            ['name' => $notifiable->name, 'site' => settings()->siteName()],
            $url,
            locale: $notifiable->preferredLocale(),
        ))->to($notifiable->email, $notifiable->name);
    }
}
