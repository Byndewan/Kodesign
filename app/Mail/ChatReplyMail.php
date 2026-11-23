<?php

namespace App\Mail;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Support\Locales;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Ke pengunjung: balasan admin saat pengunjung sudah tidak di situs. */
class ChatReplyMail extends Mailable
{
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
}
