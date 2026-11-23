<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Mail\ClientNotification;
use App\Mail\TeamNotification;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\RecurringInvoice;
use App\Models\Review;
use App\Models\Testimonial;
use App\Models\User;
use App\Services\Business\ProjectService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class RecurringAndReviewTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->founder = User::factory()->create();
        $this->actingAs($this->founder, 'web');
    }

    protected function project(bool $activated = true): ClientProject
    {
        $client = Client::query()->create([
            'name' => 'Sari', 'email' => 'sari@klien.co', 'company' => 'PT Maju', 'locale' => 'id',
            'password' => 'rahasia123', 'activated_at' => $activated ? now() : null,
        ]);

        return app(ProjectService::class)->create($client, ['title' => 'Website PT Maju', 'contract_value' => 20_000_000]);
    }

    // ================================================================ invoice berulang

    public function test_recurring_invoices_are_issued_on_schedule_and_catch_up_safely(): void
    {
        Carbon::setTestNow('2026-11-25 08:00:00');
        $project = $this->project();

        $this->post(route('app.recurring.store'), [
            'client_id' => $project->client_id, 'client_project_id' => $project->id, 'title' => 'Maintenance website',
            'items' => [['description' => 'Maintenance', 'qty' => 1, 'unit' => 'bulan', 'price' => 1_500_000]],
            'every_months' => 1, 'next_issue_date' => '2026-12-01', 'end_date' => '2027-02-28', 'due_days' => 7, 'auto_send' => true,
        ])->assertSessionHas('status');
        $recurring = RecurringInvoice::query()->firstOrFail();

        // Belum waktunya.
        $this->artisan('kodesign:billing-daily')->assertSuccessful();
        $this->assertSame(0, Invoice::query()->count());

        // 1 Desember → terbit & terkirim, judul berperiode, jadwal maju sebulan.
        Carbon::setTestNow('2026-12-01 08:00:00');
        $this->artisan('kodesign:billing-daily');
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        $this->assertSame('Maintenance website — Desember 2026', $invoice->title);
        $this->assertSame('2026-12-08', $invoice->due_date->toDateString());
        $this->assertSame($project->id, $invoice->client_project_id);
        $this->assertSame('2027-01-01', $recurring->fresh()->next_issue_date->toDateString());
        Mail::assertQueued(ClientNotification::class, fn ($m) => $m->type === 'invoice');

        // Dijalankan ulang di hari yang sama → tidak dobel.
        $this->artisan('kodesign:billing-daily');
        $this->assertSame(1, Invoice::query()->count());

        // Server mati 2 bulan → periode Jan & Feb terbit susulan, lalu jadwal selesai (lewat tanggal akhir).
        Carbon::setTestNow('2027-03-10 08:00:00');
        $this->artisan('kodesign:billing-daily');
        $this->assertSame(3, Invoice::query()->count());
        $this->assertSame(['Desember 2026', 'Januari 2027', 'Februari 2027'], Invoice::query()->orderBy('id')->pluck('period_label')->all());
        $this->assertFalse($recurring->fresh()->is_active);

        // Jadwal yang sudah menerbitkan invoice tidak dihapus, hanya dihentikan.
        $this->delete(route('app.recurring.destroy', $recurring))->assertSessionHas('status');
        $this->assertNotNull($recurring->fresh());
        Carbon::setTestNow();
    }

    public function test_draft_mode_notifies_team_and_issue_now_works(): void
    {
        $project = $this->project();
        $this->post(route('app.recurring.store'), [
            'client_id' => $project->client_id, 'title' => 'Retainer desain', 'every_months' => 3,
            'items' => [['description' => 'Retainer', 'qty' => 1, 'price' => 9_000_000]],
            'next_issue_date' => today()->addMonth()->toDateString(), 'due_days' => 14, 'auto_send' => false,
        ])->assertSessionHas('status');
        $recurring = RecurringInvoice::query()->firstOrFail();

        $this->post(route('app.recurring.issue', $recurring))->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertStringContainsString('–', $invoice->period_label, 'Periode 3 bulan berupa rentang');
        Mail::assertQueued(TeamNotification::class, fn ($m) => str_contains($m->title, 'Retainer desain'));
        $this->assertSame(today()->addMonths(4)->toDateString(), $recurring->fresh()->next_issue_date->toDateString());

        $this->post(route('app.recurring.toggle', $recurring));
        $this->assertFalse($recurring->fresh()->is_active);
        $this->post(route('app.recurring.issue', $recurring))->assertSessionHas('error');

        $this->get(route('app.recurring.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Recurring/Index')->has('templates', 1));
    }

    // ================================================================ ulasan → testimoni

    public function test_done_project_requests_review_client_submits_and_team_publishes_testimonial(): void
    {
        $project = $this->project();

        app(ProjectService::class)->update($project, ['status' => 'done']);
        $review = Review::query()->firstOrFail();
        $this->assertSame('requested', $review->status);
        Mail::assertQueued(ClientNotification::class, fn ($m) => $m->type === 'review_request' && $m->hasTo('sari@klien.co'));

        // Tidak dikirim dua kali.
        app(ProjectService::class)->update($project->fresh(), ['status' => 'revision']);
        app(ProjectService::class)->update($project->fresh(), ['status' => 'done']);
        $this->assertSame(1, Review::query()->count());

        // Klien mengisi dari portal.
        auth('web')->logout();
        $client = $project->client;
        $this->actingAs($client, 'client')->get(route('portal.projects.show', ['project' => $project, 'review' => 1]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('review.status', 'requested')->where('openReview', true));
        $this->post(route('portal.review.store', $project), ['rating' => 6, 'body' => 'x', 'display_name' => ''])->assertSessionHasErrors(['rating', 'body', 'display_name']);
        $this->post(route('portal.review.store', $project), [
            'rating' => 5, 'body' => 'Timnya responsif dan hasilnya rapi sekali.', 'display_name' => 'Sari W.', 'display_role' => 'Direktur', 'display_company' => 'PT Maju', 'allow_publish' => true,
        ])->assertSessionHas('status');
        $review->refresh();
        $this->assertSame('submitted', $review->status);
        Mail::assertQueued(TeamNotification::class, fn ($m) => str_contains($m->title, 'Ulasan baru ★5'));

        // Klien lain tidak bisa.
        $other = Client::query()->create(['name' => 'Lain', 'email' => 'lain@x.co', 'password' => 'x', 'activated_at' => now()]);
        $this->actingAs($other, 'client')->post(route('portal.review.store', $project), ['rating' => 1, 'body' => 'buruk sekali ya', 'display_name' => 'X'])->assertNotFound();

        // Tim mempublikasikan → testimoni CMS di semua bahasa situs.
        auth('client')->logout();
        $before = Testimonial::query()->count();
        $this->actingAs($this->founder, 'web')->post(route('app.reviews.publish', $review))->assertSessionHas('status');
        $testimonial = $review->fresh()->testimonial;
        $this->assertSame($before + 1, Testimonial::query()->count());
        $this->assertTrue($testimonial->is_visible);
        $this->assertSame(5, $testimonial->rating);
        $this->assertSame('Sari W.', $testimonial->name);
        $this->assertSame('Timnya responsif dan hasilnya rapi sekali.', $testimonial->translate('quote', 'en'));
        $this->assertSame('published', $review->fresh()->status);

        // Sudah tampil → klien tidak bisa mengubah lagi.
        $this->actingAs($client, 'client')->post(route('portal.review.store', $project), ['rating' => 1, 'body' => 'ubah jadi jelek', 'display_name' => 'S'])->assertSessionHas('error');

        // Sembunyikan → testimoni tidak tampil, bisa ditampilkan lagi.
        $this->actingAs($this->founder, 'web')->post(route('app.reviews.hide', $review));
        $this->assertFalse($testimonial->fresh()->is_visible);
        $this->post(route('app.reviews.publish', $review))->assertSessionHas('status');
        $this->assertTrue($testimonial->fresh()->is_visible);
        $this->assertSame($before + 1, Testimonial::query()->count(), 'Tidak membuat testimoni ganda');

        $this->get(route('app.reviews.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Reviews/Index')->where('stats.average', 5));
    }

    public function test_reviews_not_allowed_to_publish_stay_private_and_reminders_are_sent_once(): void
    {
        $project = $this->project(activated: false);
        app(ProjectService::class)->update($project, ['status' => 'done']);
        $this->assertSame(0, Review::query()->count(), 'Klien belum aktif → tidak diminta');

        $this->post(route('app.reviews.request', $project))->assertSessionHas('error');
        $project->client->forceFill(['password' => 'rahasia123', 'activated_at' => now()])->save();
        $this->post(route('app.reviews.request', $project))->assertSessionHas('status');
        $review = Review::query()->firstOrFail();

        Mail::fake();
        $review->forceFill(['requested_at' => now()->subDays(8)])->save();
        $this->artisan('kodesign:billing-daily');
        Mail::assertQueued(ClientNotification::class, fn ($m) => $m->type === 'review_reminder');
        Mail::fake();
        $this->artisan('kodesign:billing-daily');
        Mail::assertNotQueued(ClientNotification::class, fn ($m) => $m->type === 'review_reminder');

        $before = Testimonial::query()->count();
        $review->forceFill(['status' => 'submitted', 'rating' => 4, 'body' => 'Bagus', 'allow_publish' => false])->save();
        $this->post(route('app.reviews.publish', $review))->assertSessionHas('error');
        $this->assertSame($before, Testimonial::query()->count());
    }
}
