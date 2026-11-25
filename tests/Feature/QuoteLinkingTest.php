<?php

namespace Tests\Feature;

use App\Enums\LeadStage;
use App\Enums\QuoteStatus;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Quote;
use App\Models\User;
use App\Services\Billing\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Penawaran dari menu Penawaran (tanpa memilih lead/klien) tidak boleh jadi "yatim". */
class QuoteLinkingTest extends TestCase
{
    use RefreshDatabase;

    private User $founder;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->founder = User::factory()->create(['role' => 'founder']);
        $this->actingAs($this->founder, 'web');
    }

    private function quote(string $email, array $extra = [], ?ClientProject $project = null): Quote
    {
        return app(BillingService::class)->createQuote($extra + [
            'title' => 'Website Pencatatan Penjualan', 'recipient_name' => 'Abyan', 'recipient_email' => $email,
            'items' => [['description' => 'Website', 'qty' => 1, 'unit' => 'paket', 'price' => 4_500_000]],
        ], project: $project);
    }

    private function accept(Quote $quote): void
    {
        $quote->forceFill(['status' => QuoteStatus::Accepted, 'responded_at' => now()])->save();
    }

    public function test_quote_for_a_new_email_creates_a_lead_in_the_pipeline_and_follows_the_deal(): void
    {
        $quote = $this->quote('baru@contoh.co');

        $lead = Lead::query()->sole();
        $this->assertSame($lead->id, $quote->lead_id);
        $this->assertSame(LeadStage::Proposal, $lead->stage);

        $this->accept($quote);
        $this->post(route('app.leads.convert', $lead), [
            'client' => ['name' => 'Abyan', 'email' => 'baru@contoh.co', 'locale' => 'id'],
            'project' => ['title' => 'Web Pencatatan Penjualan'],
        ])->assertSessionHasNoErrors();

        $quote->refresh();
        $this->assertNotNull($quote->client_id);
        $this->assertNotNull($quote->client_project_id);

        $this->post(route('app.quotes.invoice', $quote))->assertSessionDoesntHaveErrors();
        $this->assertSame(1, Invoice::query()->where('quote_id', $quote->id)->count());
    }

    public function test_quote_for_an_existing_client_is_linked_to_that_client(): void
    {
        $client = Client::query()->create(['name' => 'Abyan', 'email' => 'klien@contoh.co', 'locale' => 'id']);

        $quote = $this->quote('KLIEN@contoh.co');

        $this->assertSame($client->id, $quote->client_id);
        $this->assertSame(0, Lead::query()->count());
    }

    public function test_an_old_unlinked_quote_is_invoiced_by_matching_the_client_email(): void
    {
        $client = Client::query()->create(['name' => 'Abyan', 'email' => 'lama@contoh.co', 'locale' => 'id']);
        $project = ClientProject::query()->create(['code' => 'CDV-2611-004', 'client_id' => $client->id, 'title' => 'Web', 'status' => 'planning']);

        // Penawaran lama (sebelum perbaikan): tidak tersambung ke lead maupun klien.
        $quote = $this->quote('lama@contoh.co');
        $quote->forceFill(['lead_id' => null, 'client_id' => null, 'client_project_id' => null])->save();
        $this->accept($quote);

        $this->post(route('app.quotes.invoice', $quote))->assertSessionDoesntHaveErrors();

        $invoice = Invoice::query()->where('quote_id', $quote->id)->sole();
        $this->assertSame($client->id, $invoice->client_id);
        $this->assertSame($project->id, $invoice->client_project_id);
        $this->assertSame($client->id, $quote->fresh()->client_id);
    }

    public function test_deal_adopts_unlinked_quotes_with_the_same_email(): void
    {
        $lead = Lead::query()->create(['name' => 'Abyan', 'email' => 'deal@contoh.co', 'source' => 'chat', 'stage' => 'negotiation']);
        $orphan = $this->quote('deal@contoh.co');
        $orphan->forceFill(['lead_id' => null])->save();

        $this->post(route('app.leads.convert', $lead), [
            'client' => ['name' => 'Abyan', 'email' => 'deal@contoh.co', 'locale' => 'id'],
            'project' => ['title' => 'Web'],
        ])->assertSessionHasNoErrors();

        $orphan->refresh();
        $this->assertSame($lead->id, $orphan->lead_id);
        $this->assertNotNull($orphan->client_id);
    }

    public function test_accepted_quote_can_be_split_into_installment_invoices(): void
    {
        $client = Client::query()->create(['name' => 'Abyan', 'email' => 'termin@contoh.co', 'locale' => 'id']);
        $project = ClientProject::query()->create(['code' => 'CDV-2611-010', 'client_id' => $client->id, 'title' => 'Web', 'status' => 'planning']);
        $quote = $this->quote('termin@contoh.co', [], $project);
        $quote->forceFill(['items' => [['description' => 'Website', 'qty' => 1, 'unit' => 'paket', 'price' => 4_500_001]], 'subtotal' => 4_500_001, 'total' => 4_500_001])->save();
        $this->accept($quote);

        $this->post(route('app.quotes.invoice', $quote), [
            'mode' => 'installments',
            'rows' => [
                ['label' => 'DP', 'percent' => 50, 'due_date' => now()->addWeek()->toDateString()],
                ['label' => 'Pelunasan', 'percent' => 50, 'due_date' => now()->addMonth()->toDateString()],
            ],
        ])->assertSessionHasNoErrors()->assertSessionMissing('error')->assertRedirect(route('app.projects.show', ['project' => $project->code, 'tab' => 'finance']));

        $invoices = Invoice::query()->where('quote_id', $quote->id)->orderBy('id')->get();
        $this->assertCount(2, $invoices);
        $this->assertTrue($invoices->every(fn ($i) => $i->client_project_id === $project->id && $i->client_id === $client->id));
        $this->assertSame(4_500_001, $invoices->sum('total'), 'Termin terakhir menyerap selisih pembulatan.');
        $this->assertStringContainsString('Website Pencatatan Penjualan — DP', $invoices[0]->title);
    }

    public function test_installments_from_quote_reject_more_than_100_percent_and_unaccepted_quotes(): void
    {
        $client = Client::query()->create(['name' => 'Abyan', 'email' => 'lebih@contoh.co', 'locale' => 'id']);
        $project = ClientProject::query()->create(['code' => 'CDV-2611-011', 'client_id' => $client->id, 'title' => 'Web', 'status' => 'planning']);
        $quote = $this->quote('lebih@contoh.co', [], $project);
        $rows = [
            ['label' => 'DP', 'percent' => 60, 'due_date' => now()->toDateString()],
            ['label' => 'Pelunasan', 'percent' => 50, 'due_date' => now()->toDateString()],
        ];

        $this->post(route('app.quotes.invoice', $quote), ['mode' => 'installments', 'rows' => $rows])->assertSessionHas('error');

        $this->accept($quote);
        $this->post(route('app.quotes.invoice', $quote), ['mode' => 'installments', 'rows' => $rows])->assertSessionHas('error');
        $this->post(route('app.quotes.invoice', $quote), ['mode' => 'installments', 'rows' => []])->assertSessionHasErrors('rows');

        $this->assertSame(0, Invoice::query()->count());
    }

    public function test_installments_need_a_project(): void
    {
        $client = Client::query()->create(['name' => 'Abyan', 'email' => 'nopro@contoh.co', 'locale' => 'id']);
        $quote = $this->quote('nopro@contoh.co');
        $this->accept($quote);

        $this->post(route('app.quotes.invoice', $quote), ['mode' => 'installments', 'rows' => [['label' => 'DP', 'percent' => 50, 'due_date' => now()->toDateString()]]])
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'butuh project'));
        $this->assertSame($client->id, $quote->fresh()->client_id);
    }

    public function test_unlinked_quote_without_any_client_explains_what_to_do(): void
    {
        $quote = $this->quote('tanpa@contoh.co');
        $quote->forceFill(['lead_id' => null])->save();
        $this->accept($quote);

        $this->post(route('app.quotes.invoice', $quote))
            ->assertSessionHas('error', fn ($msg) => str_contains($msg, 'belum terhubung ke klien') && str_contains($msg, 'tanpa@contoh.co'));
    }
}
