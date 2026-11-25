<?php

namespace App\Http\Controllers;

use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Realtime\Realtime;
use App\Services\Business\LeadService;
use App\Services\ChatService;
use App\Support\Locales;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * API chat untuk pengunjung (tanpa login). Akses percakapan memakai token rahasia
 * di header X-Chat-Token yang disimpan di localStorage browser pengunjung.
 */
class ChatController extends Controller
{
    public function __construct(protected ChatService $chat) {}

    public function start(Request $request): JsonResponse
    {
        abort_unless($this->chat->enabled(), 404);

        // Anti-bot: kolom jebakan terisi, atau form dikirim terlalu cepat setelah widget dibuka.
        // Dicatat sebagai peringatan agar pengunjung asli yang tersaring terlihat di Mode Developer.
        $elapsed = $request->input('elapsed');
        $reason = match (true) {
            filled($request->input('website')) => 'kolom jebakan terisi',
            is_numeric($elapsed) && (int) $elapsed < 1500 => 'terkirim '.(int) $elapsed.' ms setelah widget dibuka',
            default => null,
        };
        if ($reason) {
            Log::warning("Chat ditolak sebagai bot ({$reason}).", ['ip' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 200)]);

            return response()->json(['message' => 'OK'], 202);
        }

        $locale = Locales::isSupported($request->input('locale')) ? $request->input('locale') : Locales::default();
        app()->setLocale($locale);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'visitor_id' => ['required', 'uuid'],
            'page_url' => ['nullable', 'string', 'max:2048'],
            ...ChatService::messageRules(),
        ], [], [
            'name' => __('chat.name'),
            'email' => __('chat.email'),
            'body' => __('chat.message'),
            'file' => 'file',
        ]);

        [$conversation, $token] = ChatConversation::start([
            'visitor_id' => $data['visitor_id'],
            'name' => trim(strip_tags($data['name'])),
            'email' => Str::lower(trim($data['email'])),
            'locale' => $locale,
            'page_url' => $this->sameSiteUrl($data['page_url'] ?? null),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 490, ''),
        ]);

        $this->chat->created($conversation);
        $this->chat->postMessage($conversation, ChatMessage::SENDER_VISITOR, $data['body'] ?? null, $request->file('file'));

        // Otomatis masuk pipeline CRM (gagal mencatat lead tidak boleh mengganggu chat).
        rescue(fn () => app(LeadService::class)->fromChat($conversation, $data['body'] ?? null));

        return response()->json([
            'token' => $token,
            ...$this->state($conversation->refresh()),
        ], 201);
    }

    public function messages(Request $request, string $publicId): JsonResponse
    {
        $conversation = $this->conversation($request, $publicId);
        $after = max(0, (int) $request->query('after', 0));

        return response()->json($this->state($conversation, $after));
    }

    public function send(Request $request, string $publicId): JsonResponse
    {
        $conversation = $this->conversation($request, $publicId);
        app()->setLocale($conversation->locale);

        $data = $request->validate(ChatService::messageRules(), [], ['body' => __('chat.message')]);

        $message = $this->chat->postMessage($conversation, ChatMessage::SENDER_VISITOR, $data['body'] ?? null, $request->file('file'));

        return response()->json(['message' => $message->toPayload(), 'status' => $conversation->status], 201);
    }

    public function read(Request $request, string $publicId): JsonResponse
    {
        $conversation = $this->conversation($request, $publicId);
        $lastId = (int) $request->validate(['last_id' => ['required', 'integer', 'min:0']])['last_id'];

        $this->chat->markRead($conversation, ChatMessage::SENDER_VISITOR, $lastId);

        return response()->json(['ok' => true]);
    }

    /** Lampiran (signed URL, berlaku terbatas). */
    public function attachment(ChatMessage $message): StreamedResponse
    {
        abort_unless($message->hasAttachment(), 404);

        $disk = Storage::disk(ChatService::DISK);
        abort_unless($disk->exists($message->attachment_path), 404);

        $inline = $message->isImage() || $message->attachment_mime === 'application/pdf';

        return $disk->response($message->attachment_path, $message->attachment_name, [
            'Content-Type' => $message->attachment_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }

    // ---------------------------------------------------------------- helpers

    protected function conversation(Request $request, string $publicId): ChatConversation
    {
        abort_unless($this->chat->enabled(), 404);

        $conversation = ChatConversation::findForVisitor($publicId, $request->header('X-Chat-Token'));

        abort_unless($conversation, 404);

        return $conversation;
    }

    /** Status percakapan untuk widget. */
    protected function state(ChatConversation $conversation, int $after = 0): array
    {
        $messages = $conversation->messages()
            ->when($after > 0, fn ($q) => $q->where('id', '>', $after))
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->reverse()
            ->values();

        return [
            'conversation' => [
                'id' => $conversation->public_id,
                'name' => $conversation->name,
                'email' => $conversation->email,
                'status' => $conversation->status,
                'admin_last_read_id' => $conversation->admin_last_read_id,
                'visitor_last_read_id' => $conversation->visitor_last_read_id,
            ],
            'messages' => $messages->map(fn (ChatMessage $m) => $m->toPayload())->all(),
            'admin_online' => Realtime::adminOnline(),
        ];
    }

    protected function sameSiteUrl(?string $url): ?string
    {
        if (! is_string($url) || ! str_starts_with($url, rtrim(url('/'), '/'))) {
            return null;
        }

        return Str::limit($url, 2000, '');
    }
}
