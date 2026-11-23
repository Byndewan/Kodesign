<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Realtime\Realtime;
use App\Services\ChatService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class ChatController extends Controller
{
    public function __construct(protected ChatService $chat) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Cms/Chat', [
            'conversations' => $this->list($request)->map->toSummary()->values()->all(),
            'selected' => $request->query('c'),
        ]);
    }

    /** Daftar percakapan (JSON) untuk filter/pencarian & sinkronisasi. */
    public function conversations(Request $request): JsonResponse
    {
        return response()->json(['conversations' => $this->list($request)->map->toSummary()->values()]);
    }

    public function messages(ChatConversation $conversation): JsonResponse
    {
        $messages = $conversation->messages()->orderByDesc('id')->limit(300)->get()->reverse()->values();

        return response()->json([
            'conversation' => $conversation->loadMissing('latestMessage')->toSummary() + [
                'page_url' => $conversation->page_url,
                'created_at' => $conversation->created_at?->toIso8601String(),
                'visitor_last_read_id' => $conversation->visitor_last_read_id,
                'admin_last_read_id' => $conversation->admin_last_read_id,
                'visitor_online' => Realtime::visitorOnline($conversation->visitor_id),
            ],
            'messages' => $messages->map(fn (ChatMessage $m) => $m->toPayload())->all(),
        ]);
    }

    public function send(Request $request, ChatConversation $conversation): JsonResponse
    {
        $data = $request->validate(ChatService::messageRules(), [], ['body' => 'pesan', 'file' => 'file']);

        $message = $this->chat->postMessage($conversation, ChatMessage::SENDER_ADMIN, $data['body'] ?? null, $request->file('file'), $request->user());

        return response()->json(['message' => $message->toPayload()], 201);
    }

    public function read(Request $request, ChatConversation $conversation): JsonResponse
    {
        $lastId = (int) $request->validate(['last_id' => ['required', 'integer', 'min:0']])['last_id'];

        $this->chat->markRead($conversation, ChatMessage::SENDER_ADMIN, $lastId);

        return response()->json(['unread_chats' => ChatConversation::query()->unreadForAdmin()->count()]);
    }

    public function status(Request $request, ChatConversation $conversation): JsonResponse
    {
        $status = $request->validate([
            'status' => ['required', Rule::in([ChatConversation::STATUS_OPEN, ChatConversation::STATUS_CLOSED])],
        ])['status'];

        $this->chat->setStatus($conversation, $status);

        return response()->json(['conversation' => $conversation->loadMissing('latestMessage')->toSummary()]);
    }

    public function destroy(Request $request, ChatConversation $conversation): JsonResponse|RedirectResponse
    {
        $this->chat->delete($conversation);

        if ($request->expectsJson()) {
            return response()->json(['deleted' => true]);
        }

        return redirect()->route('admin.chat.index')->with('status', 'Percakapan dihapus.');
    }

    /** @return Collection<int, ChatConversation> */
    protected function list(Request $request)
    {
        $filter = (string) $request->query('filter', 'all');
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        return ChatConversation::query()
            ->with('latestMessage')
            ->when($filter === 'unread', fn (Builder $q) => $q->unreadForAdmin())
            ->when($filter === 'open', fn (Builder $q) => $q->where('status', ChatConversation::STATUS_OPEN))
            ->when($filter === 'closed', fn (Builder $q) => $q->where('status', ChatConversation::STATUS_CLOSED))
            ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $q) => $q
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhereHas('messages', fn (Builder $m) => $m->where('body', 'like', $like))))
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->limit(100)
            ->get();
    }
}
