<?php

namespace App\Services;

use App\Events\AdminDataChanged;
use App\Events\ChatConversationChanged;
use App\Events\ChatMessageSent;
use App\Events\ChatMessagesRead;
use App\Mail\ChatReplyMail;
use App\Mail\NewChatMessageMail;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\User;
use App\Realtime\Realtime;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

use function Illuminate\Support\defer;

class ChatService
{
    public const DISK = 'local'; // privat (storage/app/private), diakses lewat signed URL

    public function __construct(protected Settings $settings) {}

    /** Aturan validasi pesan (dipakai pengunjung & admin). */
    public static function messageRules(): array
    {
        return [
            'body' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => [
                'nullable', 'file', 'required_without:body',
                'mimes:'.implode(',', config('kodesign.chat.attachment_mimes')),
                'max:'.config('kodesign.chat.attachment_max_kb'),
            ],
        ];
    }

    public function enabled(): bool
    {
        return (bool) config('kodesign.chat.enabled') && (bool) $this->settings->get('chat.enabled', true);
    }

    public function postMessage(ChatConversation $conversation, string $sender, ?string $body, ?UploadedFile $file = null, ?User $user = null): ChatMessage
    {
        $body = $this->cleanBody($body);
        $attachment = $file ? $this->storeAttachment($conversation, $file) : [];
        $wasClosed = ! $conversation->isOpen();

        $message = DB::transaction(function () use ($conversation, $sender, $body, $attachment, $user) {
            $message = $conversation->messages()->create([
                'sender' => $sender,
                'user_id' => $user?->id,
                'body' => $body,
            ] + $attachment);

            $updates = ['last_message_at' => $message->created_at];

            if ($sender === ChatMessage::SENDER_VISITOR) {
                $updates += [
                    'last_visitor_message_id' => $message->id,
                    'visitor_last_read_id' => $message->id,
                    'status' => ChatConversation::STATUS_OPEN,
                ];
            } else {
                // Admin membalas = sudah membaca semua pesan pengunjung sebelumnya.
                $updates['admin_last_read_id'] = max($conversation->admin_last_read_id, $message->id);
            }

            $conversation->forceFill($updates)->save();

            return $message;
        });

        if ($wasClosed && $conversation->isOpen()) {
            Realtime::dispatch(new ChatConversationChanged($conversation, 'reopened'));
        }

        Realtime::dispatch(new ChatMessageSent($message, $conversation));

        $sender === ChatMessage::SENDER_VISITOR
            ? $this->notifyAdmin($conversation, $message)
            : $this->notifyVisitor($conversation, $message);

        return $message;
    }

    /** Tandai pesan pihak lain sudah dibaca sampai $lastId. */
    public function markRead(ChatConversation $conversation, string $reader, int $lastId): void
    {
        $maxId = (int) $conversation->messages()->max('id');
        $lastId = max(0, min($lastId, $maxId));
        $column = $reader === ChatMessage::SENDER_ADMIN ? 'admin_last_read_id' : 'visitor_last_read_id';

        if ($lastId <= $conversation->{$column}) {
            return;
        }

        $conversation->forceFill([$column => $lastId])->save();

        Realtime::dispatch(new ChatMessagesRead($conversation, $reader, $lastId));
    }

    public function setStatus(ChatConversation $conversation, string $status): void
    {
        if ($conversation->status === $status) {
            return;
        }

        $conversation->update(['status' => $status]);
        Realtime::dispatch(new ChatConversationChanged($conversation, $status === ChatConversation::STATUS_OPEN ? 'reopened' : 'closed'));
    }

    public function delete(ChatConversation $conversation): void
    {
        $event = new ChatConversationChanged($conversation, 'deleted');

        Storage::disk(self::DISK)->deleteDirectory('chat/'.$conversation->public_id);
        $conversation->delete();

        Realtime::dispatch($event);
    }

    public function created(ChatConversation $conversation): void
    {
        Realtime::dispatch(new ChatConversationChanged($conversation, 'created'));
        Realtime::defer(new AdminDataChanged('chat'));
    }

    // ---------------------------------------------------------------- internal

    protected function cleanBody(?string $body): ?string
    {
        if ($body === null) {
            return null;
        }

        // Hapus karakter kontrol (kecuali baris baru & tab). Jangan sentuh \p{Cf} (ZWJ emoji 👨‍💻).
        $body = preg_replace('/[^\P{Cc}\n\t]/u', '', $body) ?? '';
        $body = trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r\n", "\n", $body)) ?? '');

        return $body === '' ? null : Str::limit($body, 2000, '');
    }

    /** @return array<string, mixed> */
    protected function storeAttachment(ChatConversation $conversation, UploadedFile $file): array
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;
        $path = $file->storeAs('chat/'.$conversation->public_id, Str::lower((string) Str::ulid()).'.'.$extension, self::DISK);

        $name = preg_replace('/[^\pL\pN\s._()-]/u', '', pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME)) ?: 'file';

        return [
            'attachment_path' => $path,
            'attachment_name' => Str::limit(trim($name), 150, '').'.'.$extension,
            'attachment_mime' => $file->getMimeType() ?: 'application/octet-stream',
            'attachment_size' => $file->getSize(),
        ];
    }

    protected function notifyAdmin(ChatConversation $conversation, ChatMessage $message): void
    {
        $email = $this->settings->get('contact.email');

        if (! $this->settings->get('chat.notify_admin') || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->afterResponse(function () use ($conversation, $message, $email) {
            if ($this->coolingDown($conversation->admin_notified_at) || Realtime::adminOnline()) {
                return;
            }

            Mail::to($email)->send(new NewChatMessageMail($conversation, $message));
            $conversation->forceFill(['admin_notified_at' => now()])->saveQuietly();
        });
    }

    protected function notifyVisitor(ChatConversation $conversation, ChatMessage $message): void
    {
        if (! $this->settings->get('chat.notify_visitor') || ! filter_var($conversation->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $this->afterResponse(function () use ($conversation, $message) {
            if ($this->coolingDown($conversation->visitor_notified_at) || Realtime::visitorOnline($conversation->visitor_id)) {
                return;
            }

            Mail::to($conversation->email, $conversation->name)->send(new ChatReplyMail($conversation, $message));
            $conversation->forceFill(['visitor_notified_at' => now()])->saveQuietly();
        });
    }

    protected function coolingDown($lastNotifiedAt): bool
    {
        return $lastNotifiedAt !== null && $lastNotifiedAt->gt(now()->subMinutes((int) config('kodesign.chat.email_cooldown', 10)));
    }

    /** Jalankan setelah response terkirim agar pengirim chat tidak menunggu SMTP. */
    protected function afterResponse(callable $callback): void
    {
        defer(function () use ($callback) {
            try {
                $callback();
            } catch (Throwable $e) {
                Log::warning('Gagal mengirim email notifikasi chat: '.$e->getMessage());
            }
        })->always();
    }
}
