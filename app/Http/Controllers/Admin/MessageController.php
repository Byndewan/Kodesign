<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Lead;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class MessageController extends Controller
{
    public function index(Request $request): Response
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';
        $search = trim((string) $request->query('q'));
        $like = '%'.addcslashes($search, '%_\\').'%';

        $messages = ContactMessage::query()
            ->when($filter === 'unread', fn ($q) => $q->unread())
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', $like)
                ->orWhere('email', 'like', $like)
                ->orWhere('subject', 'like', $like)
                ->orWhere('message', 'like', $like)))
            ->latest()
            ->paginate(20)
            ->withQueryString();

        return Inertia::render('Cms/Messages/Index', [
            'messages' => $messages->through(fn (ContactMessage $m) => [
                'id' => $m->id, 'name' => $m->name, 'email' => $m->email, 'subject' => $m->subject,
                'excerpt' => Str::limit($m->message, 140), 'read' => $m->isRead(), 'created_at' => $m->created_at?->toIso8601String(),
            ]),
            'filter' => $filter,
            'search' => $search,
        ]);
    }

    public function show(ContactMessage $message): Response
    {
        if (! $message->isRead()) {
            $message->update(['read_at' => now()]);
        }

        $lead = Lead::query()->where('contact_message_id', $message->id)->first();

        return Inertia::render('Cms/Messages/Show', [
            'message' => [
                'id' => $message->id, 'name' => $message->name, 'email' => $message->email, 'phone' => $message->phone,
                'subject' => $message->subject, 'message' => $message->message, 'read' => $message->isRead(),
                'created_at' => $message->created_at?->toIso8601String(), 'ip' => $message->ip,
            ],
            'lead' => $lead ? ['id' => $lead->id, 'stage' => $lead->stage->label()] : null,
        ]);
    }

    public function toggle(ContactMessage $message): RedirectResponse
    {
        $message->update(['read_at' => $message->isRead() ? null : now()]);

        return back()->with('status', $message->isRead() ? 'Ditandai sudah dibaca.' : 'Ditandai belum dibaca.');
    }

    public function destroy(ContactMessage $message): RedirectResponse
    {
        $message->delete();

        return redirect()->route('admin.messages.index')->with('status', 'Pesan dihapus.');
    }
}
