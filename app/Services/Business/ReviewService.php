<?php

namespace App\Services\Business;

use App\Events\ClientProjectChanged;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Review;
use App\Models\Testimonial;
use App\Realtime\Realtime;
use App\Services\Billing\BillingException;
use App\Support\ActivityLog;
use App\Support\Locales;
use Illuminate\Support\Facades\DB;

/**
 * Ulasan klien: diminta otomatis saat project selesai, diisi di portal,
 * lalu tim mempublikasikannya sebagai testimoni di website (bila klien mengizinkan).
 */
class ReviewService
{
    public function __construct(protected Notifier $notifier) {}

    /** Minta ulasan (sekali per project). Tidak mengirim ulang bila sudah diminta/diisi. */
    public function request(ClientProject $project, bool $force = false): ?Review
    {
        $project->loadMissing('client');
        $client = $project->client;

        $review = Review::query()->firstOrNew(['client_project_id' => $project->id]);
        if ($review->exists && $review->status !== 'requested') {
            return $review;
        }
        if ($review->exists && ! $force) {
            return $review;
        }
        // Klien yang belum aktif tidak bisa membuka portal — tim bisa meminta manual setelah klien aktif.
        if (! $client->isActivated()) {
            return null;
        }

        $review->fill([
            'client_id' => $client->id,
            'status' => 'requested',
            'locale' => $client->preferredLocale(),
            'display_name' => $review->display_name ?? $client->name,
            'display_company' => $review->display_company ?? $client->company,
            'requested_at' => now(),
        ])->save();

        $this->notifier->client($client, 'review_request', ['project' => $project->title], route('portal.projects.show', ['project' => $project, 'review' => 1]));
        ActivityLog::project($project, 'review.requested', 'Klien diminta memberi ulasan', false, $review);

        return $review;
    }

    /** @param  array{rating: int, body: string, display_name: string, display_role?: string|null, display_company?: string|null, allow_publish?: bool}  $data */
    public function submit(Review $review, Client $client, array $data): Review
    {
        if ($review->client_id !== $client->id) {
            abort(404);
        }
        if (in_array($review->status, ['published'], true)) {
            throw new BillingException(__('portal.review.locked'));
        }

        $review->fill([
            'rating' => (int) $data['rating'],
            'body' => trim($data['body']),
            'display_name' => trim($data['display_name']),
            'display_role' => $data['display_role'] ?? null,
            'display_company' => $data['display_company'] ?? null,
            'allow_publish' => (bool) ($data['allow_publish'] ?? false),
            'status' => 'submitted',
            'submitted_at' => now(),
        ])->save();

        $project = $review->project;
        ActivityLog::project($project, 'review.submitted', "Klien memberi ulasan ★{$review->rating}", false, $review);
        $this->notifier->team($project, "Ulasan baru ★{$review->rating} — {$project->title}",
            "{$client->name} memberi ulasan".($review->allow_publish ? ' dan mengizinkan dipublikasikan di website.' : ' (tidak untuk dipublikasikan).'),
            route('app.reviews.index'), $review->body);
        Realtime::defer(new ClientProjectChanged($project->id, $project->code, 'review', "Ulasan baru ★{$review->rating}", true), 'project-'.$project->id);

        return $review;
    }

    /** Jadikan testimoni di website (Testimonial CMS) — hanya bila klien mengizinkan. */
    public function publish(Review $review): Testimonial
    {
        if (! $review->allow_publish || ! in_array($review->status, ['submitted', 'hidden'], true)) {
            throw new BillingException('Hanya ulasan yang diizinkan klien untuk dipublikasikan yang bisa ditampilkan di website.');
        }

        return DB::transaction(function () use ($review) {
            $review->loadMissing('project');
            // Teks klien dipakai di semua bahasa situs (bisa diterjemahkan nanti dari CMS).
            $text = fn (?string $value) => $value ? array_fill_keys(Locales::codes(), $value) : null;

            $testimonial = $review->testimonial ?? new Testimonial;
            $testimonial->fill([
                'name' => $review->display_name,
                'company' => $review->display_company,
                'role' => $text($review->display_role),
                'quote' => $text($review->body),
                'rating' => $review->rating,
                'project_id' => $review->project?->portfolio_project_id,
                'is_visible' => true,
                'sort_order' => $testimonial->sort_order ?? 0,
            ])->save();

            $review->forceFill(['status' => 'published', 'testimonial_id' => $testimonial->id])->save();
            ActivityLog::project($review->project, 'review.published', 'Ulasan klien dipublikasikan sebagai testimoni', false, $review);

            return $testimonial;
        });
    }

    /** Sembunyikan dari website (testimoni tidak dihapus agar bisa ditampilkan lagi). */
    public function hide(Review $review): Review
    {
        DB::transaction(function () use ($review) {
            $review->testimonial?->update(['is_visible' => false]);
            $review->forceFill(['status' => 'hidden'])->save();
        });

        return $review;
    }

    /** Pengingat sekali, 7 hari setelah diminta. @return int jumlah email */
    public function sendReminders(): int
    {
        $count = 0;
        Review::query()->whereHas('project')->with(['client', 'project'])->where('status', 'requested')->whereNull('reminded_at')
            ->where('requested_at', '<=', now()->subDays(7))
            ->each(function (Review $review) use (&$count) {
                $this->notifier->client($review->client, 'review_reminder', ['project' => $review->project->title],
                    route('portal.projects.show', ['project' => $review->project, 'review' => 1]));
                $review->forceFill(['reminded_at' => now()])->save();
                $count++;
            });

        return $count;
    }
}
