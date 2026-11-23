<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ChatMessage extends Model
{
    public const SENDER_VISITOR = 'visitor';

    public const SENDER_ADMIN = 'admin';

    protected $fillable = [
        'conversation_id', 'sender', 'user_id', 'body',
        'attachment_path', 'attachment_name', 'attachment_mime', 'attachment_size',
    ];

    protected $hidden = ['attachment_path'];

    protected function casts(): array
    {
        return ['attachment_size' => 'integer'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(ChatConversation::class, 'conversation_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasAttachment(): bool
    {
        return filled($this->attachment_path);
    }

    public function isImage(): bool
    {
        return $this->hasAttachment() && str_starts_with((string) $this->attachment_mime, 'image/');
    }

    /** URL sementara (signed) untuk lampiran — file disimpan privat. */
    public function attachmentUrl(): ?string
    {
        if (! $this->hasAttachment()) {
            return null;
        }

        return URL::temporarySignedRoute('chat.attachment', now()->addDays(7), ['message' => $this->id]);
    }

    public function preview(): string
    {
        if (filled($this->body)) {
            return Str::limit((string) $this->body, 80);
        }

        return $this->isImage() ? '📷 Gambar' : '📎 '.($this->attachment_name ?: 'File');
    }

    /** Data yang dikirim ke browser (pengunjung & admin). */
    public function toPayload(): array
    {
        return [
            'id' => $this->id,
            'sender' => $this->sender,
            'body' => $this->body,
            'attachment' => $this->hasAttachment() ? [
                'name' => $this->attachment_name,
                'mime' => $this->attachment_mime,
                'size' => $this->attachment_size,
                'is_image' => $this->isImage(),
                'url' => $this->attachmentUrl(),
            ] : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
