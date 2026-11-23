<?php

namespace App\Mail;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Ke admin: ada chat baru saat admin sedang offline. */
class NewChatMessageMail extends Mailable
{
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
