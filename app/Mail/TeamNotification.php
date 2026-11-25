<?php

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Email ke tim (founder): aktivitas klien di portal. */
class TeamNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    public function __construct(
        public string $title,
        public string $intro,
        public string $actionUrl,
        public ?string $body = null,
    ) {
        $this->locale('id');
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal.team', text: 'mail.portal.team-text');
    }
}
