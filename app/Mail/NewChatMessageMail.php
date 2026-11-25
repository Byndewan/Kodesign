<?php

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Ke admin: ada chat baru saat admin sedang offline.
 * Dikirim lewat antrean: email yang lambat/gagal tidak boleh membuat chat macet.
 */
class NewChatMessageMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    /** Percakapan/pesan sudah dihapus sebelum terkirim → job dibuang, bukan dicatat gagal. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ChatConversation $conversation, public ChatMessage $chatMessage) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            replyTo: [new Address($this->conversation->email, $this->conversation->name)],
            subject: 'Chat baru dari '.$this->conversation->name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.chat.admin',
            text: 'mail.chat.admin-text',
            with: ['url' => route('admin.chat.index', ['c' => $this->conversation->public_id])],
        );
    }
}
