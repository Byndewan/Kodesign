<?php

namespace App\Models;

use App\Support\Locales;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Throwable;

class ChatConversation extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_CLOSED = 'closed';

    protected $fillable = [
        'public_id', 'token_hash', 'token_encrypted', 'visitor_id', 'name', 'email', 'locale', 'status',
        'page_url', 'ip', 'user_agent', 'visitor_last_read_id', 'admin_last_read_id', 'last_visitor_message_id',
        'last_message_at', 'visitor_notified_at', 'admin_notified_at',
    ];

    protected $hidden = ['token_hash', 'token_encrypted', 'ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'visitor_last_read_id' => 'integer',
            'admin_last_read_id' => 'integer',
            'last_visitor_message_id' => 'integer',
            'last_message_at' => 'datetime',
            'visitor_notified_at' => 'datetime',
            'admin_notified_at' => 'datetime',
        ];
    }

    /**
     * Buat percakapan baru + token rahasia untuk pengunjung.
     *
     * @return array{0: self, 1: string} [percakapan, token polos]
     */
    public static function start(array $attributes): array
    {
        $token = Str::random(48);

        $conversation = static::query()->create($attributes + [
            'public_id' => (string) Str::uuid(),
            'token_hash' => static::hashToken($token),
            'token_encrypted' => Crypt::encryptString($token),
            'status' => self::STATUS_OPEN,
            'last_message_at' => now(),
        ]);

        return [$conversation, $token];
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** Cari percakapan milik pengunjung berdasarkan public id + token rahasia. */
    public static function findForVisitor(?string $publicId, ?string $token): ?self
    {
        if (! is_string($publicId) || ! Str::isUuid($publicId) || ! is_string($token) || strlen($token) < 20 || strlen($token) > 100) {
            return null;
        }

        $conversation = static::query()->where('public_id', $publicId)->first();

        return $conversation && hash_equals($conversation->token_hash, static::hashToken($token)) ? $conversation : null;
    }

    public function plainToken(): ?string
    {
        try {
            return Crypt::decryptString($this->token_encrypted);
        } catch (Throwable) {
            return null;
        }
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'conversation_id');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(ChatMessage::class, 'conversation_id')->latestOfMany();
    }

    public function scopeUnreadForAdmin(Builder $query): void
    {
        $query->whereColumn('last_visitor_message_id', '>', 'admin_last_read_id');
    }

    public function isUnreadForAdmin(): bool
    {
        return $this->last_visitor_message_id > $this->admin_last_read_id;
    }

    public function isOpen(): bool
    {
        return $this->status === self::STATUS_OPEN;
    }

    public function channelName(): string
    {
        return 'chat.'.$this->public_id;
    }

    /** Link untuk melanjutkan chat dari email (memuat token). */
    public function continueUrl(): ?string
    {
        $token = $this->plainToken();

        if (! $token) {
            return null;
        }

        $locale = Locales::isSupported($this->locale) ? $this->locale : Locales::default();

        return route('home', ['locale' => $locale]).'?chat='.$this->public_id.'.'.$token;
    }

    /** Ringkasan untuk daftar percakapan di admin. */
    public function toSummary(): array
    {
        $latest = $this->relationLoaded('latestMessage') ? $this->latestMessage : null;

        return [
            'id' => $this->public_id,
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'status' => $this->status,
            'visitor_id' => $this->visitor_id,
            'unread' => $this->isUnreadForAdmin(),
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'preview' => $latest ? $latest->preview() : '',
            'preview_sender' => $latest?->sender,
        ];
    }
}
