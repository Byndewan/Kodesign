<?php

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Support\Locales;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Ke pengunjung: balasan admin saat pengunjung sudah tidak di situs.
 * Dikirim lewat antrean: email yang lambat/gagal tidak boleh membuat chat macet.
 */
class ChatReplyMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    /** Percakapan/pesan sudah dihapus sebelum terkirim → job dibuang, bukan dicatat gagal. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public ChatConversation $conversation, public ChatMessage $chatMessage)
    {
        $this->locale(Locales::isSupported($conversation->locale) ? $conversation->locale : Locales::default());
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('chat.mail.subject', ['site' => settings()->siteName()]));
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.chat.reply',
            text: 'mail.chat.reply-text',
            with: ['url' => $this->conversation->continueUrl() ?? route('home', ['locale' => $this->locale])],
        );
    }

    /** Berisi link lanjutkan chat (token percakapan): tidak disimpan untuk dikirim ulang. */
    public function resendable(): bool
    {
        return false;
    }
}
