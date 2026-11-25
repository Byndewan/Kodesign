<?php

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use App\Models\ContactMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Dikirim lewat antrean: email yang lambat/gagal tidak boleh membuat form kontak macet. */
class NewContactMessage extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    /** Pesan sudah dihapus sebelum terkirim → job dibuang, bukan dicatat gagal. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ContactMessage $contactMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->contactMessage->email, $this->contactMessage->name)],
            subject: 'Pesan baru dari '.$this->contactMessage->name.($this->contactMessage->subject ? ': '.$this->contactMessage->subject : ''),
        );
    }

    public function content(): Content
    {
        return new Content(text: 'mail.contact-message');
    }
}
