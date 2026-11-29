<?php

namespace App\Http\Controllers\App;

use App\Http\Controllers\Controller;
use App\Models\ClientProject;
use App\Models\Review;
use App\Services\Business\ReviewService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Ulasan klien → testimoni di website. */
class ReviewController extends Controller
{
    public function __construct(protected ReviewService $reviews) {}

    public function index(Request $request): Response
    {
        $status = (string) $request->query('status', 'all');
        $submitted = Review::query()->whereHas('project')->whereNotNull('rating');

        return Inertia::render('App/Reviews/Index', [
            'reviews' => Review::query()->whereHas('project')->with(['project', 'client', 'testimonial'])
                ->when(in_array($status, ['requested', 'submitted', 'published', 'hidden'], true), fn ($q) => $q->where('status', $status))
                ->latest('updated_at')->paginate(30)->withQueryString()
                ->through(fn (Review $r) => [
                    'id' => $r->id,
                    'status' => $r->status,
                    'rating' => $r->rating,
                    'body' => $r->body,
                    'display_name' => $r->display_name,
                    'display_role' => $r->display_role,
                    'display_company' => $r->display_company,
                    'allow_publish' => $r->allow_publish,
                    'project' => ['code' => $r->project->code, 'title' => $r->project->title],
                    'client' => $r->client->name,
                    'requested_at' => $r->requested_at?->toIso8601String(),
                    'submitted_at' => $r->submitted_at?->toIso8601String(),
                    'reminded_at' => $r->reminded_at?->toIso8601String(),
                ]),
            'status' => $status,
            'stats' => [
                'average' => round((float) (clone $submitted)->avg('rating'), 1),
                'count' => (clone $submitted)->count(),
                'waiting' => Review::query()->whereHas('project')->where('status', 'requested')->count(),
                'published' => Review::query()->whereHas('project')->where('status', 'published')->count(),
            ],
        ]);
    }

    public function publish(Review $review): RedirectResponse
    {
        $this->reviews->publish($review);

        return back()->with('status', 'Ulasan tampil di website sebagai testimoni. Bisa diterjemahkan/diatur dari CMS → Testimoni.');
    }

    public function hide(Review $review): RedirectResponse
    {
        $this->reviews->hide($review);

        return back()->with('status', 'Ulasan disembunyikan dari website.');
    }

    /** Minta ulasan manual (mis. project lama, atau klien baru saja mengaktifkan akun). */
    public function request(ClientProject $project): RedirectResponse
    {
        $review = $this->reviews->request($project, force: true);

        return back()->with($review ? 'status' : 'error', $review
            ? ($review->status === 'requested' ? 'Permintaan ulasan dikirim ke email klien.' : 'Klien sudah memberi ulasan untuk project ini.')
            : 'Klien belum mengaktifkan akun portal. Kirim ulang undangan dulu.');
    }
}
