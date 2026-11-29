<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceVoided;
use App\Events\Billing\PaymentReversed;
use App\Events\Billing\PaymentVerified;
use App\Mail\ClientNotification;
use App\Mail\TeamNotification;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Quote;
use App\Models\User;
use App\Services\Billing\BillingService;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\PdfRenderer;
use App\Services\Business\ProjectService;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class BillingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $founder;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        Storage::fake('local');
        Storage::fake('uploads');
        $this->founder = User::factory()->create(['name' => 'Raka Founder']);
    }

    protected function client(string $email = 'sari@klien.co', string $locale = 'id'): Client
    {
        return Client::query()->create([
            'name' => 'Sari Wijaya', 'email' => $email, 'company' => 'PT Maju', 'locale' => $locale,
            'password' => 'rahasia123', 'activated_at' => now(),
        ]);
    }

    protected function project(Client $client): ClientProject
    {
        $this->actingAs($this->founder, 'web');

        return app(ProjectService::class)->create($client, ['title' => 'Website PT Maju', 'contract_value' => 20_000_000]);
    }

    /** @return array<string, mixed> */
    protected function invoiceData(array $override = []): array
    {
        return $override + [
            'title' => 'Website PT Maju — DP',
            'issue_date' => today()->toDateString(),
            'due_date' => today()->addDays(14)->toDateString(),
            'items' => [
                ['description' => 'Desain UI', 'qty' => 2, 'unit' => 'halaman', 'price' => 1_500_000],
                ['description' => 'Development', 'qty' => 1, 'unit' => null, 'price' => 7_000_000],
            ],
            'discount' => 1_000_000,
            'ppn' => false,
            'notes' => 'Terima kasih.',
        ];
    }

    protected function issuedInvoice(?Client $client = null): Invoice
    {
        $client ??= $this->client();
        $project = $this->project($client);
        $this->actingAs($this->founder, 'web')
            ->post(route('app.invoices.store'), $this->invoiceData(['client_id' => $client->id, 'client_project_id' => $project->id, 'issue' => true]))
            ->assertSessionHasNoErrors();

        return Invoice::query()->latest('id')->firstOrFail();
    }

    protected function bankAccount(): PaymentAccount
    {
        return PaymentAccount::query()->create(['type' => 'bank', 'provider' => 'BCA', 'account_name' => 'PT Codevas', 'account_number' => '1234567890']);
    }

    // ================================================================ perhitungan & penomoran

    public function test_totals_discount_and_ppn_are_calculated_and_ppn_requires_setting(): void
    {
        $client = $this->client();
        $billing = app(BillingService::class);
        $this->actingAs($this->founder, 'web');

        $invoice = $billing->createInvoice($client, $this->invoiceData(['ppn' => true]));
        $this->assertSame(10_000_000, $invoice->subtotal);
        $this->assertSame(1_000_000, $invoice->discount);
        $this->assertSame(0, $invoice->ppn_amount, 'PPN nonaktif secara default (belum PKP)');
        $this->assertSame(9_000_000, $invoice->total);

        app(BillingSettings::class)->save(['ppn_enabled' => true, 'ppn_rate' => 11] + app(BillingSettings::class)->all());
        $withPpn = app(BillingService::class)->createInvoice($client, $this->invoiceData(['ppn' => true]));
        $this->assertSame(990_000, $withPpn->ppn_amount);
        $this->assertSame(9_990_000, $withPpn->total);
        $this->assertSame(9_000_000, $withPpn->dpp());

        // Diskon tidak boleh melebihi subtotal; qty desimal dibulatkan ke Rupiah.
        $odd = app(BillingService::class)->createInvoice($client, $this->invoiceData([
            'items' => [['description' => 'Jam konsultasi', 'qty' => 1.5, 'price' => 333_333]],
            'discount' => 99_999_999,
            'ppn' => false,
        ]));
        $this->assertSame(500_000, $odd->subtotal);
        $this->assertSame(0, $odd->total);
    }

    public function test_numbers_are_sequential_per_month_and_drafts_do_not_consume_numbers(): void
    {
        $client = $this->client();
        $billing = app(BillingService::class);
        $this->actingAs($this->founder, 'web');

        $a = $billing->createInvoice($client, $this->invoiceData());
        $draft = $billing->createInvoice($client, $this->invoiceData());
        $b = $billing->createInvoice($client, $this->invoiceData());

        $billing->deleteInvoice($draft);
        $billing->issueInvoice($a);
        $billing->issueInvoice($b);

        $period = now()->format('ym');
        $this->assertSame("INV-{$period}-001", $a->number);
        $this->assertSame("INV-{$period}-002", $b->number);
        $this->assertNull(Invoice::query()->find($draft->id));
    }

    // ================================================================ penawaran

    public function test_quote_for_lead_is_sent_viewed_accepted_and_follows_the_deal(): void
    {
        $lead = Lead::query()->create(['name' => 'Budi', 'email' => 'budi@toko.co', 'company' => 'Toko Budi', 'service' => 'Website', 'source' => 'chat', 'stage' => 'contacted']);
        $this->actingAs($this->founder, 'web');

        $this->get(route('app.quotes.create', ['lead' => $lead->id]))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Quotes/Form')->where('defaults.recipient_email', 'budi@toko.co'));

        $this->post(route('app.quotes.store'), [
            'lead_id' => $lead->id,
            'title' => 'Website Toko Budi',
            'recipient_name' => 'Budi', 'recipient_email' => 'budi@toko.co', 'recipient_company' => 'Toko Budi',
            'locale' => 'en',
            'issue_date' => today()->toDateString(),
            'valid_until' => today()->addDays(14)->toDateString(),
            'items' => [['description' => 'Website company profile', 'qty' => 1, 'price' => 12_000_000]],
            'send' => true,
        ])->assertSessionHasNoErrors();

        $quote = Quote::query()->firstOrFail();
        $this->assertSame(QuoteStatus::Sent, $quote->status);
        $this->assertSame('QUO-'.now()->format('ym').'-001', $quote->number);
        $this->assertSame(LeadStage::Proposal, $lead->fresh()->stage);

        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'quote'
            && $mail->hasTo('budi@toko.co') && $mail->locale === 'en'
            && $mail->pdf === ['kind' => 'quote', 'id' => $quote->id]
            && $mail->actionUrl === $quote->publicUrl());

        // Halaman publik: tanpa login, dalam bahasa penawaran; tim membuka tidak dihitung "dilihat".
        $this->get($quote->publicUrl())->assertOk();
        $this->assertNull($quote->fresh()->viewed_at);
        auth('web')->logout();
        $this->get($quote->publicUrl())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Portal/Public/Quote')
            ->where('canRespond', true)
            ->where('quote.status.label', 'Awaiting response')
            ->missing('quote.public_url'));
        $this->assertNotNull($quote->fresh()->viewed_at);
        $this->get(route('quotes.public.pdf', $quote->token))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('quotes.public', str_repeat('x', 48)))->assertNotFound();

        // Terima: nama wajib.
        $this->post(route('quotes.public.respond', $quote->token), ['accept' => true])->assertSessionHasErrors('name');
        $this->post(route('quotes.public.respond', $quote->token), ['accept' => true, 'name' => 'Budi Santoso'])->assertSessionHas('status');
        $quote->refresh();
        $this->assertSame(QuoteStatus::Accepted, $quote->status);
        $this->assertSame('Budi Santoso', $quote->accepted_by_name);
        $this->assertSame(LeadStage::Negotiation, $lead->fresh()->stage);
        Mail::assertQueued(TeamNotification::class, fn ($mail) => str_contains($mail->title, 'diterima'));

        // Tidak bisa ditanggapi dua kali.
        $this->post(route('quotes.public.respond', $quote->token), ['accept' => false])->assertSessionHas('error');

        // Belum jadi klien → invoice dari penawaran ditolak dengan pesan jelas.
        $this->actingAs($this->founder, 'web')->post(route('app.quotes.invoice', $quote))->assertSessionHas('error');

        // Deal → penawaran ikut pindah ke klien & project, lalu invoice draf dibuat dari penawaran.
        $this->post(route('app.leads.convert', $lead), [
            'client' => ['name' => 'Budi', 'email' => 'budi@toko.co', 'locale' => 'en'],
            'project' => ['title' => 'Website Toko Budi', 'contract_value' => $quote->total],
            'template' => false,
        ])->assertSessionHasNoErrors();
        $quote->refresh();
        $this->assertNotNull($quote->client_id);
        $this->assertNotNull($quote->client_project_id);

        $this->post(route('app.quotes.invoice', $quote))->assertRedirect();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertSame(InvoiceStatus::Draft, $invoice->status);
        $this->assertSame($quote->id, $invoice->quote_id);
        $this->assertSame(12_000_000, $invoice->total);
        $this->assertSame($quote->client_project_id, $invoice->client_project_id);
    }

    public function test_draft_quotes_are_private_and_expired_quotes_cannot_be_accepted(): void
    {
        $this->actingAs($this->founder, 'web');
        $billing = app(BillingService::class);
        $quote = $billing->createQuote([
            'title' => 'Branding', 'recipient_name' => 'Ani', 'recipient_email' => 'ani@x.co',
            'items' => [['description' => 'Logo', 'qty' => 1, 'price' => 5_000_000]],
        ]);
        auth('web')->logout();

        $this->get($quote->publicUrl())->assertNotFound();

        $this->actingAs($this->founder, 'web');
        $billing->sendQuote($quote);
        $quote->forceFill(['valid_until' => today()->subDay()])->save();
        auth('web')->logout();

        $this->get($quote->publicUrl())->assertOk()->assertInertia(fn (Assert $page) => $page->where('canRespond', false)->where('quote.status.value', 'expired'));
        $this->post(route('quotes.public.respond', $quote->token), ['accept' => true, 'name' => 'Ani'])->assertSessionHas('error');
        $this->assertSame(QuoteStatus::Expired, $quote->fresh()->status);

        // Perintah harian menandai penawaran kedaluwarsa lain.
        $this->actingAs($this->founder, 'web');
        $other = $billing->sendQuote($billing->createQuote(['title' => 'X', 'recipient_name' => 'A', 'recipient_email' => 'a@x.co', 'items' => [['description' => 'x', 'qty' => 1, 'price' => 1]]]));
        $other->forceFill(['valid_until' => today()->subDays(2)])->save();
        $this->artisan('codevas:billing-daily')->assertSuccessful();
        $this->assertSame(QuoteStatus::Expired, $other->fresh()->status);
    }

    // ================================================================ invoice → pembayaran → kwitansi

    public function test_full_invoice_payment_flow_with_proof_verification_and_pph23(): void
    {
        Event::fake([InvoiceIssued::class, PaymentVerified::class]);
        $this->bankAccount();
        $client = $this->client();
        $project = $this->project($client);

        // Draf → tidak terlihat di portal.
        $this->actingAs($this->founder, 'web')->post(route('app.invoices.store'), $this->invoiceData(['client_id' => $client->id, 'client_project_id' => $project->id]))
            ->assertSessionHasNoErrors();
        $invoice = Invoice::query()->firstOrFail();
        $this->assertNull($invoice->number);
        $this->actingAs($client, 'client')->get(route('portal.invoices.show', $invoice))->assertNotFound();
        // Draf: belum ada email ke klien (email ke founder soal rekening baru memang dikirim).
        Mail::assertNotQueued(ClientNotification::class);

        // Terbitkan → nomor, email ber-PDF, event pembukuan.
        $this->actingAs($this->founder, 'web')->post(route('app.invoices.issue', $invoice))->assertSessionHas('status');
        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Sent, $invoice->status);
        Event::assertDispatched(InvoiceIssued::class);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'invoice' && $mail->hasTo('sari@klien.co')
            && $mail->pdf === ['kind' => 'invoice', 'id' => $invoice->id]
            && $mail->actionUrl === route('portal.invoices.show', $invoice));

        // Portal: invoice + cara bayar.
        $this->actingAs($client, 'client')->get(route('portal.billing'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/Billing/Index')->has('invoices', 1)->where('stats.outstanding', 9_000_000));
        $this->get(route('portal.invoices.show', $invoice))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Portal/Billing/Invoice')
                ->where('invoice.balance', 9_000_000)->has('accounts', 1)->where('invoice.status.label', 'Belum dibayar'));
        $this->get(route('portal.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // Bukti melebihi sisa tagihan ditolak di kolom nominal (salah ketik nol terlihat jelas); bukti wajib.
        $this->post(route('portal.invoices.pay', $invoice), ['amount' => 90_000_000, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->image('bukti.png')])
            ->assertSessionHasErrors(['amount' => __('portal.billing.amount_over', ['max' => 'Rp 9.000.000'])]);
        $this->post(route('portal.invoices.pay', $invoice), ['amount' => 1_000, 'method' => 'bank', 'paid_at' => today()->toDateString()])
            ->assertSessionHasErrors('proof');

        // Klien badan memotong PPh 23 (2% × DPP 9 jt = 180 rb) → transfer 8.820.000.
        $this->post(route('portal.invoices.pay', $invoice), [
            'amount' => 8_820_000, 'method' => 'bank', 'payment_account_id' => PaymentAccount::query()->value('id'),
            'paid_at' => today()->toDateString(), 'reference' => 'TRF123', 'notes' => 'Dipotong PPh 23',
            'proof' => UploadedFile::fake()->image('bukti.png'),
        ])->assertSessionHas('status');

        $payment = Payment::query()->firstOrFail();
        $this->assertSame(PaymentStatus::Pending, $payment->status);
        $this->assertSame('client', $payment->submitted_by_type);
        Storage::disk('local')->assertExists($payment->proof_path);
        Mail::assertQueued(TeamNotification::class, fn ($mail) => str_contains($mail->title, 'Bukti pembayaran'));
        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status, 'Belum berubah sebelum diverifikasi');

        // Verifikasi tim + PPh 23 → LUNAS, kwitansi.
        $this->actingAs($this->founder, 'web')->get(route('app.invoices.show', $invoice))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('App/Invoices/Show')->has('payments', 1)->where('payments.0.status.value', 'pending'));

        $this->post(route('app.payments.verify', $payment), ['withholding_amount' => 180_001])->assertSessionHas('error');
        $this->post(route('app.payments.verify', $payment), ['withholding_amount' => 180_000])->assertSessionHas('status');

        $payment->refresh();
        $invoice->refresh();
        $this->assertSame(PaymentStatus::Verified, $payment->status);
        $this->assertSame('KW-'.now()->format('ym').'-001', $payment->number);
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(9_000_000, $invoice->amount_paid);
        $this->assertNotNull($invoice->paid_at);
        Event::assertDispatched(PaymentVerified::class);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'payment_paid' && $mail->pdf === ['kind' => 'receipt', 'id' => $payment->id]);

        // Kwitansi hanya untuk klien pemilik.
        $this->actingAs($client, 'client')->get(route('portal.payments.receipt', $payment))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $other = $this->client('lain@klien.co');
        $this->actingAs($other, 'client')->get(route('portal.payments.receipt', $payment))->assertNotFound();
        $this->get(route('portal.invoices.show', $invoice))->assertNotFound();
        $this->post(route('portal.invoices.pay', $invoice), ['amount' => 1, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->image('x.png')])->assertNotFound();

        // Riwayat project (portal) mencatat invoice & pembayaran.
        $this->actingAs($client, 'client')->get(route('portal.projects.show', $project))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('activities', fn ($items) => collect($items)->contains(fn ($a) => str_contains($a['description'], 'diterima'))));
    }

    public function test_team_can_record_partial_payments_and_reverse_a_verification(): void
    {
        Event::fake([PaymentReversed::class, InvoiceVoided::class]);
        $invoice = $this->issuedInvoice();

        $this->actingAs($this->founder, 'web')->post(route('app.invoices.payments.store', $invoice), [
            'amount' => 4_000_000, 'method' => 'qris', 'paid_at' => today()->toDateString(),
        ])->assertSessionHas('status');

        $invoice->refresh();
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(5_000_000, $invoice->balance());
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'payment_verified');

        // Ada pembayaran → isi invoice terkunci, void ditolak.
        $this->put(route('app.invoices.update', $invoice), $this->invoiceData(['items' => [['description' => 'Lain', 'qty' => 1, 'price' => 1]], 'due_date' => today()->addDays(30)->toDateString()]))
            ->assertSessionHasNoErrors();
        $invoice->refresh();
        $this->assertSame(9_000_000, $invoice->total, 'Item tidak berubah setelah ada pembayaran');
        $this->assertSame(today()->addDays(30)->toDateString(), $invoice->due_date->toDateString());
        $this->post(route('app.invoices.void', $invoice), ['reason' => 'Salah'])->assertSessionHas('error');

        // Batalkan verifikasi → status kembali, lalu void berhasil.
        $payment = Payment::query()->firstOrFail();
        $this->post(route('app.payments.reverse', $payment), ['reason' => 'Dana tidak masuk'])->assertSessionHas('status');
        $this->assertSame(InvoiceStatus::Sent, $invoice->fresh()->status);
        Event::assertDispatched(PaymentReversed::class);

        $this->post(route('app.invoices.void', $invoice), ['reason' => 'Project dibatalkan'])->assertSessionHas('status');
        $this->assertSame(InvoiceStatus::Void, $invoice->fresh()->status);
        Event::assertDispatched(InvoiceVoided::class);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'invoice_void' && $mail->pdf === null);

        // Invoice terbit tidak bisa dihapus.
        $this->delete(route('app.invoices.destroy', $invoice))->assertSessionHas('error');
    }

    public function test_rejected_proof_notifies_client_and_void_rejects_pending_payments(): void
    {
        $invoice = $this->issuedInvoice();
        $client = $invoice->client;

        $this->actingAs($client, 'client')->post(route('portal.invoices.pay', $invoice), [
            'amount' => 1_000_000, 'method' => 'ewallet', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->create('bukti.pdf', 200, 'application/pdf'),
        ])->assertSessionHas('status');
        $payment = Payment::query()->firstOrFail();

        $this->actingAs($this->founder, 'web')->post(route('app.payments.reject', $payment), ['reason' => 'Nominal tidak sesuai mutasi'])->assertSessionHas('status');
        $this->assertSame(PaymentStatus::Rejected, $payment->fresh()->status);
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'payment_rejected' && $mail->body === 'Nominal tidak sesuai mutasi');

        $this->actingAs($client, 'client')->post(route('portal.invoices.pay', $invoice), [
            'amount' => 1_000_000, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->image('b.png'),
        ]);
        $this->actingAs($this->founder, 'web')->post(route('app.invoices.void', $invoice), ['reason' => 'Batal'])->assertSessionHas('status');
        $this->assertSame(0, Payment::query()->where('status', 'pending')->count());
    }

    public function test_client_cannot_send_proof_twice_for_the_same_balance(): void
    {
        $invoice = $this->issuedInvoice(); // 9 jt
        $client = $invoice->client;
        $pay = fn (int $amount) => $this->actingAs($client, 'client')->post(route('portal.invoices.pay', $invoice), [
            'amount' => $amount, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->image('bukti.png'),
        ]);

        // Sebagian dikirim (3 jt) → yang masih bisa dikirim tinggal 6 jt.
        $pay(3_000_000)->assertSessionHas('status');
        $this->get(route('portal.invoices.show', $invoice))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hasPending', true)->where('pendingAmount', 3_000_000)->where('payableAmount', 6_000_000));
        $pay(6_000_001)->assertSessionHasErrors(['amount' => __('portal.billing.amount_over', ['max' => 'Rp 6.000.000'])]);
        $this->assertSame(1, Payment::query()->count());

        // Sisanya dikirim → lunas menunggu verifikasi; kiriman ulang (klik ganda / lupa) ditolak.
        $pay(6_000_000)->assertSessionHas('status');
        $this->get(route('portal.invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page->where('payableAmount', 0));
        $pay(6_000_000)->assertSessionHas('error', __('portal.billing.already_pending'));
        $this->assertSame(2, Payment::query()->count());

        // Bukti ditolak tim → klien boleh mengirim ulang sejumlah yang ditolak.
        $rejected = Payment::query()->where('amount', 6_000_000)->firstOrFail();
        $this->actingAs($this->founder, 'web')->post(route('app.payments.reject', $rejected), ['reason' => 'Double input'])->assertSessionHas('status');
        $this->actingAs($client, 'client')->get(route('portal.invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page->where('payableAmount', 6_000_000));
        $pay(6_000_000)->assertSessionHas('status');
    }

    public function test_installments_split_exactly_and_create_drafts(): void
    {
        $client = $this->client();
        $project = $this->project($client);

        $this->actingAs($this->founder, 'web')->post(route('app.projects.installments', $project), [
            'base' => 10_000_001,
            'rows' => [
                ['label' => 'Termin 1 — DP', 'percent' => 50, 'due_date' => today()->toDateString()],
                ['label' => 'Termin 2', 'percent' => 30, 'due_date' => today()->addMonth()->toDateString()],
                ['label' => 'Pelunasan', 'percent' => 20, 'due_date' => today()->addMonths(2)->toDateString()],
            ],
        ])->assertSessionHas('status');

        $invoices = Invoice::query()->orderBy('id')->get();
        $this->assertCount(3, $invoices);
        $this->assertSame(10_000_001, $invoices->sum('total'));
        $this->assertSame([5_000_001, 3_000_000, 2_000_000], $invoices->pluck('total')->all());
        $this->assertTrue($invoices->every(fn ($i) => $i->status === InvoiceStatus::Draft && $i->client_project_id === $project->id));
        $this->assertStringContainsString('(50%)', $invoices[0]->items[0]['description']);

        $this->post(route('app.projects.installments', $project), [
            'base' => 1000, 'rows' => [['label' => 'A', 'percent' => 70, 'due_date' => today()->toDateString()], ['label' => 'B', 'percent' => 40, 'due_date' => today()->toDateString()]],
        ])->assertSessionHas('error');
    }

    public function test_reminders_are_sent_before_due_and_weekly_when_overdue(): void
    {
        $invoice = $this->issuedInvoice();
        $invoice->forceFill(['sent_at' => now()->subDays(10), 'due_date' => today()->addDays(2)])->save();
        Mail::fake();

        $this->artisan('codevas:billing-daily')->assertSuccessful();
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'invoice_reminder');

        // Belum lewat jatuh tempo → tidak diulang.
        Mail::fake();
        $this->artisan('codevas:billing-daily');
        Mail::assertNothingQueued();

        // Lewat jatuh tempo, sudah 7 hari sejak pengingat terakhir → pengingat "overdue".
        $invoice->forceFill(['due_date' => today()->subDays(5), 'last_reminded_at' => now()->subDays(8)])->save();
        $this->artisan('codevas:billing-daily');
        Mail::assertQueued(ClientNotification::class, fn ($mail) => $mail->type === 'invoice_overdue');

        Mail::fake();
        $this->artisan('codevas:billing-daily');
        Mail::assertNothingQueued();

        // Pengingat bisa dimatikan.
        app(BillingSettings::class)->save(['reminders_enabled' => false] + app(BillingSettings::class)->all());
        $invoice->forceFill(['last_reminded_at' => now()->subDays(30)])->save();
        $this->artisan('codevas:billing-daily');
        Mail::assertNothingQueued();
    }

    // ================================================================ dokumen & keamanan

    public function test_pdfs_render_in_both_languages(): void
    {
        $this->bankAccount();
        $renderer = app(PdfRenderer::class);
        $invoice = $this->issuedInvoice($this->client('en@klien.co', 'en'));
        $this->actingAs($this->founder, 'web')->post(route('app.invoices.payments.store', $invoice), ['amount' => 9_000_000, 'method' => 'bank', 'paid_at' => today()->toDateString()]);

        foreach (['id', 'en'] as $locale) {
            $this->assertStringStartsWith('%PDF', $renderer->invoice($invoice->fresh(), $locale));
            $this->assertStringStartsWith('%PDF', $renderer->receipt(Payment::query()->firstOrFail(), $locale));
        }

        $quote = app(BillingService::class)->createQuote(['title' => 'Q', 'recipient_name' => 'A', 'recipient_email' => 'a@x.co', 'items' => [['description' => 'x', 'qty' => 1, 'price' => 1000]]]);
        $this->assertStringStartsWith('%PDF', $renderer->quote($quote));
        $this->get(route('app.invoices.pdf', $invoice))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route('app.quotes.pdf', $quote))->assertOk();

        $this->assertSame('Sembilan juta rupiah', Money::words(9_000_000));
        $this->assertSame('Nine million rupiah', Money::words(9_000_000, 'en'));
        $this->assertSame('Rp 9.000.000', Money::format(9_000_000));
    }

    public function test_payment_proof_requires_signed_url_and_back_office_requires_team_login(): void
    {
        $invoice = $this->issuedInvoice();
        $this->actingAs($invoice->client, 'client')->post(route('portal.invoices.pay', $invoice), [
            'amount' => 500_000, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->image('bukti.png'),
        ]);
        $payment = Payment::query()->firstOrFail();

        $this->get(route('billing.proof', $payment))->assertForbidden();
        $this->get($payment->proofUrl())->assertOk();

        // Klien tidak bisa mengakses back-office tagihan.
        auth('web')->logout();
        $this->get(route('app.invoices.index'))->assertRedirect('/admin/login');
        $this->post(route('app.payments.verify', $payment))->assertRedirect('/admin/login');
        $this->assertSame(PaymentStatus::Pending, $payment->fresh()->status);

        // Bukti berbahaya ditolak.
        $this->post(route('portal.invoices.pay', $invoice), [
            'amount' => 1, 'method' => 'bank', 'paid_at' => today()->toDateString(), 'proof' => UploadedFile::fake()->create('x.html', 10, 'text/html'),
        ])->assertSessionHasErrors('proof');
    }

    public function test_billing_settings_and_payment_accounts(): void
    {
        $this->actingAs($this->founder, 'web');

        $this->get(route('app.billing.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Settings/Billing')->where('settings.ppn_enabled', false));

        $settings = app(BillingSettings::class)->all();
        $this->put(route('app.billing.update'), ['invoice_prefix' => 'inv/x'] + $settings)->assertSessionHasErrors('invoice_prefix');
        $this->put(route('app.billing.update'), ['invoice_prefix' => 'kds', 'company_npwp' => '01.234.567.8-901.000'] + $settings)->assertSessionHasNoErrors();
        $this->assertSame('KDS', app(BillingSettings::class)->get('invoice_prefix'));

        // Rekening bank wajib nomor; QRIS wajib gambar.
        $this->post(route('app.billing.accounts.store'), ['type' => 'bank', 'provider' => 'BCA'])->assertSessionHasErrors(['account_number', 'account_name']);
        $this->post(route('app.billing.accounts.store'), ['type' => 'qris', 'provider' => 'QRIS'])->assertSessionHasErrors('qris');
        $this->post(route('app.billing.accounts.store'), ['type' => 'qris', 'provider' => 'QRIS Codevas', 'qris' => UploadedFile::fake()->image('qris.png', 400, 400)])->assertSessionHasNoErrors();

        $qris = PaymentAccount::query()->firstOrFail();
        Storage::disk('uploads')->assertExists($qris->qris_path);
        $this->assertStringStartsWith('payment/', $qris->qris_path);

        // Rekening yang sudah dipakai dinonaktifkan, bukan dihapus.
        $invoice = $this->issuedInvoice();
        $this->post(route('app.invoices.payments.store', $invoice), ['amount' => 100, 'method' => 'qris', 'payment_account_id' => $qris->id, 'paid_at' => today()->toDateString()]);
        $this->delete(route('app.billing.accounts.destroy', $qris))->assertSessionHas('status');
        $this->assertFalse($qris->fresh()->is_active);

        $bank = $this->bankAccount();
        $this->delete(route('app.billing.accounts.destroy', $bank));
        $this->assertNull($bank->fresh());
    }

    public function test_back_office_screens_render(): void
    {
        $invoice = $this->issuedInvoice();
        $this->actingAs($this->founder, 'web');

        $this->get(route('app.invoices.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Invoices/Index')
            ->has('invoices.data', 1)->where('stats.outstanding', 9_000_000));
        $this->get(route('app.invoices.create', ['project' => $invoice->project->code]))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Invoices/Form')
            ->where('defaults.client_id', $invoice->client_id));
        $this->get(route('app.invoices.edit', $invoice))->assertOk();
        $this->get(route('app.quotes.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Quotes/Index'));
        $this->get(route('app.payments.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('App/Payments/Index'));
        $this->get(route('app.projects.show', $invoice->project))->assertOk()->assertInertia(fn (Assert $page) => $page->has('invoices', 1));
        $this->get(route('app.clients.show', $invoice->client))->assertOk()->assertInertia(fn (Assert $page) => $page->has('invoices', 1));
    }
}
