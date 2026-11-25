<?php

namespace App\Services\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\LeadStage;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\QuoteStatus;
use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceRevised;
use App\Events\Billing\InvoiceVoided;
use App\Events\Billing\PaymentReversed;
use App\Events\Billing\PaymentVerified;
use App\Events\ClientBillingChanged;
use App\Events\LeadsChanged;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\User;
use App\Realtime\Realtime;
use App\Services\Business\Notifier;
use App\Support\ActivityLog;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Alur tagihan: penawaran → invoice (termin) → pembayaran manual (bukti transfer) → verifikasi → kwitansi.
 * Setiap perubahan dicatat di riwayat, dikirim realtime, dan memicu event untuk pembukuan.
 */
class BillingService
{
    public const PROOF_MIMES = 'jpg,jpeg,png,webp,pdf';

    public const PROOF_MAX_KB = 10240;

    public function __construct(
        protected BillingSettings $settings,
        protected DocumentNumber $numbers,
        protected Notifier $notifier,
    ) {}

    // ================================================================ PENAWARAN

    /** @param  array<string, mixed>  $data */
    public function createQuote(array $data, ?Lead $lead = null, ?Client $client = null, ?ClientProject $project = null): Quote
    {
        $client ??= $project?->client;

        // Penawaran dari menu Penawaran (tanpa memilih lead/klien) disambungkan lewat email penerima:
        // klien terdaftar → lead yang masih berjalan → lead baru. Tanpa ini penawaran "yatim": tidak masuk
        // pipeline, tidak ikut saat Deal, dan tidak bisa dibuatkan invoice.
        if (! $lead && ! $client && filled($data['recipient_email'] ?? null)) {
            [$lead, $client] = $this->linkByEmail($data);
        }

        $locale = $data['locale'] ?? $client?->preferredLocale() ?? 'id';
        $issue = isset($data['issue_date']) ? now()->parse($data['issue_date']) : today();

        $quote = new Quote([
            'lead_id' => $lead?->id,
            'client_id' => $client?->id,
            'client_project_id' => $project?->id,
            'title' => $data['title'],
            'recipient_name' => $data['recipient_name'] ?? $client?->name ?? $lead?->name,
            'recipient_email' => $data['recipient_email'] ?? $client?->email ?? $lead?->email,
            'recipient_company' => $data['recipient_company'] ?? $client?->company ?? $lead?->company,
            'locale' => $locale,
            'issue_date' => $issue,
            'valid_until' => $data['valid_until'] ?? $issue->copy()->addDays((int) $this->settings->get('quote_valid_days')),
            'status' => QuoteStatus::Draft,
            'notes' => $data['notes'] ?? null,
            'terms' => array_key_exists('terms', $data) ? $data['terms'] : $this->settings->quoteTerms($locale),
            'created_by' => auth('web')->id(),
        ]);

        if (! $quote->recipient_email) {
            throw new BillingException('Email penerima penawaran wajib diisi.');
        }

        $quote->fillItems($data['items'], (int) ($data['discount'] ?? 0), $this->ppnRate($data))->save();

        ActivityLog::billing($quote, 'quote.created', "Penawaran dibuat: {$quote->title} (".Money::format($quote->total).')');
        $this->changed($quote);

        return $quote;
    }

    /** @param  array<string, mixed>  $data */
    public function updateQuote(Quote $quote, array $data): Quote
    {
        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Expired], true)) {
            throw new BillingException('Penawaran yang sudah diterima/ditolak tidak bisa diubah. Duplikat sebagai penawaran baru.');
        }

        $quote->fill(collect($data)->only(['title', 'recipient_name', 'recipient_email', 'recipient_company', 'locale', 'issue_date', 'valid_until', 'notes', 'terms'])->all());
        $quote->fillItems($data['items'], (int) ($data['discount'] ?? 0), $this->ppnRate($data, $quote->ppn_rate))->save();

        ActivityLog::billing($quote, 'quote.updated', "Penawaran {$quote->displayNumber()} diperbarui");
        $this->changed($quote);

        return $quote;
    }

    public function sendQuote(Quote $quote, bool $email = true): Quote
    {
        if (! in_array($quote->status, [QuoteStatus::Draft, QuoteStatus::Sent, QuoteStatus::Expired], true)) {
            throw new BillingException('Penawaran ini sudah '.strtolower($quote->status->label()).'.');
        }

        $quote->number ??= $this->numbers->next('quote', (string) $this->settings->get('quote_prefix'));
        if ($quote->valid_until && $quote->valid_until->lt(today())) {
            $quote->valid_until = today()->addDays((int) $this->settings->get('quote_valid_days'));
        }
        $resend = $quote->status === QuoteStatus::Sent;
        $quote->status = QuoteStatus::Sent;
        $quote->sent_at = now();
        $quote->save();

        if ($email) {
            $this->notifier->recipient($quote->recipient_email, $quote->recipient_name, $quote->locale, 'quote', [
                'number' => $quote->number,
                'title' => $quote->title,
                'total' => Money::format($quote->total, $quote->locale),
                'valid_until' => $quote->valid_until?->locale($quote->locale)->translatedFormat('j F Y') ?? '—',
            ], $quote->publicUrl(), $quote->notes, ['kind' => 'quote', 'id' => $quote->id]);
        }

        // Lead yang menerima penawaran otomatis masuk tahap "Proposal".
        if ($quote->lead && in_array($quote->lead->stage, [LeadStage::New, LeadStage::Contacted], true)) {
            $quote->lead->forceFill(['stage' => LeadStage::Proposal])->save();
            Realtime::defer(new LeadsChanged($quote->lead_id), 'leads');
        }

        ActivityLog::billing($quote, 'quote.sent', ($resend ? 'Penawaran dikirim ulang: ' : 'Penawaran dikirim: ')."{$quote->number} ke {$quote->recipient_email}");
        $this->changed($quote);

        return $quote;
    }

    /** Diterima/ditolak — oleh penerima (link publik) atau dicatat manual oleh tim. */
    public function respondQuote(Quote $quote, bool $accept, ?string $name = null, ?string $reason = null, bool $byRecipient = false): Quote
    {
        if ($quote->isExpired()) {
            $quote->forceFill(['status' => QuoteStatus::Expired])->save();
        }

        if ($quote->status !== QuoteStatus::Sent) {
            throw new BillingException($byRecipient
                ? __('portal.quote.not_open')
                : 'Hanya penawaran berstatus "Terkirim" yang bisa diterima/ditolak.');
        }

        $quote->forceFill([
            'status' => $accept ? QuoteStatus::Accepted : QuoteStatus::Declined,
            'responded_at' => now(),
            'accepted_by_name' => $accept ? ($name ?: $quote->recipient_name) : null,
            'decline_reason' => $accept ? null : $reason,
        ])->save();

        $who = $byRecipient ? ($name ?: $quote->recipient_name) : (auth('web')->user()?->name ?? 'Tim');
        $text = $accept
            ? "Penawaran {$quote->number} DITERIMA oleh {$who}"
            : "Penawaran {$quote->number} ditolak oleh {$who}".($reason ? ": {$reason}" : '');

        ActivityLog::billing($quote, $accept ? 'quote.accepted' : 'quote.declined', $text);

        if ($accept && $quote->lead && ! in_array($quote->lead->stage, [LeadStage::Won, LeadStage::Lost], true)) {
            $quote->lead->forceFill(['stage' => LeadStage::Negotiation])->save();
        }

        if ($byRecipient) {
            $this->notifier->team(
                $quote->project,
                $accept ? "Penawaran {$quote->number} diterima 🎉" : "Penawaran {$quote->number} ditolak",
                $text.'.'.($accept && $quote->lead && ! $quote->client_id ? ' Buka lead lalu klik "Deal" untuk membuat klien & project.' : ''),
                route('app.quotes.show', $quote),
                $reason,
            );
        }

        if ($quote->lead_id) {
            Realtime::defer(new LeadsChanged($quote->lead_id), 'leads'); // toast lewat ClientBillingChanged
        }
        $this->changed($quote, $byRecipient ? $text : null, $byRecipient);

        return $quote;
    }

    public function deleteQuote(Quote $quote): void
    {
        if ($quote->invoices()->exists()) {
            throw new BillingException('Penawaran ini sudah dibuatkan invoice, tidak bisa dihapus.');
        }

        ActivityLog::billing($quote, 'quote.deleted', "Penawaran {$quote->displayNumber()} dihapus");
        $quote->delete();
        $this->changed($quote);
    }

    /** Tandai penawaran yang lewat masa berlaku. @return int jumlah yang kedaluwarsa */
    public function expireQuotes(): int
    {
        return Quote::query()->where('status', QuoteStatus::Sent->value)
            ->whereDate('valid_until', '<', today())
            ->update(['status' => QuoteStatus::Expired->value, 'updated_at' => now()]);
    }

    /** Penawaran diterima → invoice draf dengan item yang sama. */
    public function invoiceFromQuote(Quote $quote, ?ClientProject $project = null): Invoice
    {
        if ($quote->status !== QuoteStatus::Accepted) {
            throw new BillingException('Hanya penawaran yang sudah diterima yang bisa dibuatkan invoice.');
        }

        [$client, $project] = $this->quoteParties($quote, $project);

        return $this->createInvoice($client, [
            'title' => $quote->title,
            'items' => $quote->items,
            'discount' => $quote->discount,
            'ppn' => $quote->ppn_rate > 0,
            'notes' => $quote->notes,
        ], $project, $quote);
    }

    /**
     * Termin (mis. DP 50% + pelunasan) langsung dari penawaran yang diterima.
     *
     * @param  list<array{label: string, percent: float|int|string, due_date: string}>  $rows
     */
    public function installmentsFromQuote(Quote $quote, array $rows): Collection
    {
        if ($quote->status !== QuoteStatus::Accepted) {
            throw new BillingException('Hanya penawaran yang sudah diterima yang bisa dibuatkan invoice.');
        }

        [, $project] = $this->quoteParties($quote);

        if (! $project) {
            throw new BillingException('Termin butuh project. Klien ini punya lebih dari satu (atau belum punya) project berjalan — buat termin dari tab Keuangan project yang dimaksud.');
        }

        return $this->createInstallments($project, $quote->dpp(), $rows, $quote->ppn_rate > 0, $quote);
    }

    /**
     * Klien & project untuk invoice dari penawaran. Penawaran lama yang belum tersambung dicarikan
     * kliennya lewat email penerima (dan project bila klien hanya punya satu yang berjalan).
     *
     * @return array{0: Client, 1: ?ClientProject}
     */
    protected function quoteParties(Quote $quote, ?ClientProject $project = null): array
    {
        $project ??= $quote->project;
        $client = $quote->client ?? $project?->client;

        if (! $client && ($client = Client::query()->where('email', Str::lower(trim((string) $quote->recipient_email)))->first())) {
            $openProjects = $client->projects()->whereNotIn('status', ['done', 'cancelled'])->get();
            $project ??= $openProjects->count() === 1 ? $openProjects->first() : null;
            $quote->forceFill(['client_id' => $client->id, 'client_project_id' => $quote->client_project_id ?? $project?->id])->save();
        }

        if (! $client) {
            throw new BillingException($quote->lead
                ? "Penawaran ini masih untuk lead \"{$quote->lead->name}\". Klik \"Deal\" di lead tersebut dulu agar klien & project dibuat."
                : "Penawaran ini belum terhubung ke klien. Lakukan \"Deal\" untuk {$quote->recipient_email} dulu, lalu coba lagi.");
        }

        return [$client, $project];
    }

    // ================================================================ INVOICE

    /** @param  array<string, mixed>  $data */
    public function createInvoice(Client $client, array $data, ?ClientProject $project = null, ?Quote $quote = null): Invoice
    {
        if ($project && $project->client_id !== $client->id) {
            throw new BillingException('Project tidak milik klien ini.');
        }

        $issue = isset($data['issue_date']) ? now()->parse($data['issue_date']) : today();

        $invoice = new Invoice([
            'client_id' => $client->id,
            'client_project_id' => $project?->id,
            'quote_id' => $quote?->id,
            'title' => $data['title'],
            'issue_date' => $issue,
            'due_date' => $data['due_date'] ?? $issue->copy()->addDays((int) $this->settings->get('due_days')),
            'status' => InvoiceStatus::Draft,
            'notes' => $data['notes'] ?? null,
            'terms' => array_key_exists('terms', $data) ? $data['terms'] : $this->settings->terms($client->preferredLocale()),
            'created_by' => auth('web')->id(),
        ]);

        $invoice->fillItems($data['items'], (int) ($data['discount'] ?? 0), $this->ppnRate($data, $quote?->ppn_rate))->save();

        ActivityLog::billing($invoice, 'invoice.created', "Invoice draf dibuat: {$invoice->title} (".Money::format($invoice->total).')');
        $this->changed($invoice);

        return $invoice;
    }

    /** @param  array<string, mixed>  $data */
    public function updateInvoice(Invoice $invoice, array $data): Invoice
    {
        if ($invoice->status === InvoiceStatus::Void) {
            throw new BillingException('Invoice yang dibatalkan tidak bisa diubah.');
        }

        $invoice->fill(collect($data)->only(['due_date', 'notes', 'terms'])->all());

        if ($invoice->hasVerifiedPayments()) {
            // Isi tagihan terkunci setelah ada pembayaran; hanya jatuh tempo & catatan.
            $invoice->save();
            ActivityLog::billing($invoice, 'invoice.updated', "Jatuh tempo/catatan invoice {$invoice->displayNumber()} diperbarui");
            $this->changed($invoice);

            return $invoice;
        }

        $before = $invoice->total;
        $invoice->fill(collect($data)->only(['title', 'issue_date'])->all());
        $invoice->fillItems($data['items'], (int) ($data['discount'] ?? 0), $this->ppnRate($data, $invoice->ppn_rate));
        $invoice->save();

        if ($invoice->status->isIssued()) {
            InvoiceRevised::dispatch($invoice);
            ActivityLog::billing($invoice, 'invoice.revised', "Invoice {$invoice->number} direvisi: ".Money::format($before).' → '.Money::format($invoice->total));
        } else {
            ActivityLog::billing($invoice, 'invoice.updated', "Invoice draf diperbarui ({$invoice->title})");
        }

        $this->changed($invoice);

        return $invoice;
    }

    /** Terbitkan: beri nomor, kirim ke klien (PDF terlampir), muncul di portal. */
    public function issueInvoice(Invoice $invoice, bool $email = true): Invoice
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw new BillingException('Invoice ini sudah diterbitkan.');
        }
        if ($invoice->total <= 0) {
            throw new BillingException('Total invoice harus lebih dari 0.');
        }

        DB::transaction(function () use ($invoice) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== InvoiceStatus::Draft) {
                throw new BillingException('Invoice ini sudah diterbitkan.');
            }

            $invoice->number = $this->numbers->next('invoice', (string) $this->settings->get('invoice_prefix'));
            $invoice->status = InvoiceStatus::Sent;
            $invoice->sent_at = now();
            $invoice->save();
        });

        InvoiceIssued::dispatch($invoice);

        if ($email) {
            $this->emailInvoice($invoice, 'invoice');
        }

        ActivityLog::billing($invoice, 'invoice.issued', "Invoice {$invoice->number} diterbitkan: ".Money::format($invoice->total), true, null, [
            'number' => $invoice->number,
        ]);
        $this->changed($invoice, null, false, $invoice->client->preferredLocale() === 'en' ? "New invoice {$invoice->number}" : "Invoice baru {$invoice->number}");

        return $invoice;
    }

    /** Kirim ulang invoice / pengingat. */
    public function remind(Invoice $invoice, bool $automatic = false): void
    {
        if (! $invoice->status->isOutstanding()) {
            throw new BillingException('Invoice ini tidak punya tagihan terbuka.');
        }

        $this->emailInvoice($invoice, $invoice->isOverdue() ? 'invoice_overdue' : 'invoice_reminder');
        $invoice->forceFill(['last_reminded_at' => now()])->save();

        ActivityLog::billing($invoice, 'invoice.reminded', ($automatic ? 'Pengingat otomatis' : 'Pengingat').' invoice '.$invoice->number.' dikirim ke '.$invoice->client->email);
    }

    public function voidInvoice(Invoice $invoice, string $reason): Invoice
    {
        if ($invoice->status === InvoiceStatus::Draft) {
            throw new BillingException('Invoice draf cukup dihapus.');
        }
        if ($invoice->status === InvoiceStatus::Void) {
            throw new BillingException('Invoice ini sudah dibatalkan.');
        }
        if ($invoice->hasVerifiedPayments()) {
            throw new BillingException('Invoice sudah ada pembayaran terverifikasi. Batalkan verifikasi pembayarannya dulu.');
        }

        DB::transaction(function () use ($invoice, $reason) {
            $invoice->payments()->where('status', PaymentStatus::Pending->value)->update([
                'status' => PaymentStatus::Rejected->value,
                'rejection_reason' => 'Invoice dibatalkan',
                'updated_at' => now(),
            ]);
            $invoice->forceFill(['status' => InvoiceStatus::Void, 'voided_at' => now(), 'void_reason' => $reason])->save();
        });

        InvoiceVoided::dispatch($invoice);
        $this->emailInvoice($invoice, 'invoice_void', $reason, false);
        ActivityLog::billing($invoice, 'invoice.voided', "Invoice {$invoice->number} dibatalkan: {$reason}", true, null, ['number' => $invoice->number]);
        $this->changed($invoice);

        return $invoice;
    }

    public function deleteInvoice(Invoice $invoice): void
    {
        if ($invoice->status !== InvoiceStatus::Draft) {
            throw new BillingException('Hanya invoice draf yang bisa dihapus. Invoice yang sudah terbit dibatalkan (void).');
        }

        ActivityLog::billing($invoice, 'invoice.deleted', "Invoice draf dihapus: {$invoice->title}");
        $invoice->delete();
        $this->changed($invoice);
    }

    public function duplicateInvoice(Invoice $invoice): Invoice
    {
        return $this->createInvoice($invoice->client, [
            'title' => $invoice->title,
            'items' => $invoice->items,
            'discount' => $invoice->discount,
            'ppn' => $invoice->ppn_rate > 0,
            'notes' => $invoice->notes,
            'terms' => $invoice->terms,
        ], $invoice->project);
    }

    /**
     * Termin pembayaran project: DP 50%, 30%, 20%, dst. → beberapa invoice draf.
     * Pembulatan dimasukkan ke termin terakhir agar jumlahnya tepat sama dengan nilai dasar.
     *
     * @param  list<array{label: string, percent: float|int|string, due_date: string}>  $rows
     * @return Collection<int, Invoice>
     */
    public function createInstallments(ClientProject $project, int $base, array $rows, bool $ppn = false, ?Quote $quote = null): Collection
    {
        $totalPercent = array_sum(array_map(fn ($r) => (float) $r['percent'], $rows));
        if ($base <= 0 || $totalPercent <= 0 || $totalPercent > 100.0001) {
            throw new BillingException('Nilai dasar harus > 0 dan total persentase termin maksimal 100%.');
        }

        $project->loadMissing('client');
        $amounts = array_map(fn ($r) => (int) round($base * (float) $r['percent'] / 100), $rows);
        if (abs($totalPercent - 100) < 0.0001) {
            $amounts[count($amounts) - 1] = $base - array_sum(array_slice($amounts, 0, -1));
        }

        $name = $quote?->title ?? $project->title;

        return DB::transaction(fn () => collect($rows)->map(function ($row, $i) use ($project, $amounts, $ppn, $quote, $name) {
            $percent = rtrim(rtrim(number_format((float) $row['percent'], 2, ',', ''), '0'), ',');

            return $this->createInvoice($project->client, [
                'title' => "{$name} — {$row['label']}",
                'due_date' => $row['due_date'],
                'items' => [[
                    'description' => "{$row['label']} ({$percent}%) — {$name}",
                    'qty' => 1,
                    'unit' => null,
                    'price' => $amounts[$i],
                ]],
                'ppn' => $ppn,
            ], $project, $quote);
        }));
    }

    // ================================================================ PEMBAYARAN

    /**
     * Klien mengunggah bukti transfer dari portal → menunggu verifikasi tim.
     *
     * @param  array{amount: int, method: string, payment_account_id?: int|null, paid_at: string, reference?: string|null, notes?: string|null}  $data
     */
    public function submitPayment(Invoice $invoice, Client $client, array $data, UploadedFile $proof): Payment
    {
        if ($invoice->client_id !== $client->id) {
            abort(404);
        }
        // Dikunci per invoice: dua kiriman bersamaan (klik ganda, dua tab) tidak bisa sama-sama lolos.
        $payment = DB::transaction(function () use ($invoice, $client, $data, $proof) {
            $locked = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            if (! $locked->status->isOutstanding()) {
                throw new BillingException(__('portal.billing.not_payable'));
            }

            // Bukti yang masih menunggu verifikasi sudah "mengklaim" sebagian sisa tagihan.
            $pending = $locked->pendingAmount();
            $available = max(0, $locked->balance() - $pending);
            $locale = app()->getLocale();

            if ($available === 0) {
                throw new BillingException(__('portal.billing.already_pending'));
            }
            if ((int) $data['amount'] > $available) {
                throw new BillingException($pending > 0
                    ? __('portal.billing.amount_too_high_pending', ['max' => Money::format($available, $locale), 'pending' => Money::format($pending, $locale)])
                    : __('portal.billing.amount_too_high', ['max' => Money::format($available, $locale)]));
            }

            return $this->newPayment($locked, $data, $client, $proof);
        });

        ActivityLog::billing($invoice, 'payment.submitted', 'Bukti pembayaran '.Money::format($payment->amount)." untuk {$invoice->number} diunggah klien", false, $payment);

        $this->notifier->team(
            $invoice->project,
            "Bukti pembayaran {$invoice->number}: ".Money::format($payment->amount),
            "{$client->name} mengunggah bukti pembayaran untuk invoice {$invoice->number} ({$invoice->title}). Mohon cek mutasi rekening lalu verifikasi.",
            route('app.invoices.show', $invoice),
            $payment->notes,
        );

        $this->changed($invoice, "{$client->name}: bukti bayar ".Money::format($payment->amount)." ({$invoice->number})", true);

        return $payment;
    }

    /**
     * Tim mencatat pembayaran (mis. transfer yang sudah dicek di mutasi) — langsung terverifikasi.
     *
     * @param  array<string, mixed>  $data
     */
    public function recordPayment(Invoice $invoice, User $user, array $data, ?UploadedFile $proof = null): Payment
    {
        if (! $invoice->status->isOutstanding()) {
            throw new BillingException('Invoice ini tidak punya tagihan terbuka.');
        }

        $payment = $this->newPayment($invoice, $data, $user, $proof);

        return $this->verifyPayment($payment, $user, (int) ($data['withholding_amount'] ?? 0), $data['withholding_type'] ?? 'pph23');
    }

    /** @param  'pph23'|'pph_final'  $withholdingType  jenis potongan pajak oleh klien */
    public function verifyPayment(Payment $payment, User $user, int $withholding = 0, string $withholdingType = 'pph23'): Payment
    {
        if ($payment->status !== PaymentStatus::Pending) {
            throw new BillingException('Pembayaran ini sudah '.strtolower($payment->status->label()).'.');
        }

        $invoice = $payment->invoice;
        if (! $invoice->status->isOutstanding()) {
            throw new BillingException('Invoice ini tidak punya tagihan terbuka.');
        }

        $withholding = max(0, $withholding);
        if ($payment->amount + $withholding > $invoice->balance()) {
            throw new BillingException('Jumlah pembayaran + PPh 23 ('.Money::format($payment->amount + $withholding).') melebihi sisa tagihan ('.Money::format($invoice->balance()).').');
        }

        DB::transaction(function () use ($payment, $user, $withholding, $withholdingType, $invoice) {
            $lockedInvoice = Invoice::query()->whereKey($invoice->id)->lockForUpdate()->firstOrFail();
            $lockedPayment = Payment::query()->whereKey($payment->id)->lockForUpdate()->firstOrFail();
            if ($lockedPayment->status !== PaymentStatus::Pending || ! $lockedInvoice->status->isOutstanding()) {
                throw new BillingException('Pembayaran ini sudah diproses oleh anggota tim lain. Muat ulang halaman.');
            }
            if ($payment->amount + $withholding > $lockedInvoice->balance()) {
                throw new BillingException('Jumlah pembayaran melebihi sisa tagihan ('.Money::format($lockedInvoice->balance()).').');
            }

            $payment->forceFill([
                'withholding_amount' => $withholding,
                'withholding_type' => $withholdingType === 'pph_final' ? 'pph_final' : 'pph23',
                'status' => PaymentStatus::Verified,
                'number' => $payment->number ?? $this->numbers->next('receipt', (string) $this->settings->get('receipt_prefix')),
                'verified_by' => $user->id,
                'verified_at' => now(),
                'rejection_reason' => null,
            ])->save();

            $invoice->recalculate();
        });

        PaymentVerified::dispatch($payment);

        $invoice->refresh();
        $locale = $invoice->client->preferredLocale();
        $this->notifier->client($invoice->client, $invoice->status === InvoiceStatus::Paid ? 'payment_paid' : 'payment_verified', [
            'number' => $invoice->number,
            'amount' => Money::format($payment->settledAmount(), $locale),
            'balance' => Money::format($invoice->balance(), $locale),
            'receipt' => $payment->number,
        ], route('portal.invoices.show', $invoice), null, ['kind' => 'receipt', 'id' => $payment->id]);

        ActivityLog::billing($invoice, 'payment.verified', 'Pembayaran '.Money::format($payment->settledAmount())." untuk {$invoice->number} diterima ({$payment->number})"
            .($invoice->status === InvoiceStatus::Paid ? ' — LUNAS' : ''), true, $payment, [
                'number' => $invoice->number,
                'amount' => Money::format($payment->settledAmount(), $locale),
            ]);
        $this->changed($invoice, null, false, $locale === 'en' ? "Payment received for {$invoice->number}" : "Pembayaran {$invoice->number} diterima");

        return $payment;
    }

    public function rejectPayment(Payment $payment, string $reason): Payment
    {
        if ($payment->status !== PaymentStatus::Pending) {
            throw new BillingException('Hanya pembayaran yang menunggu verifikasi yang bisa ditolak.');
        }

        $payment->forceFill(['status' => PaymentStatus::Rejected, 'rejection_reason' => $reason])->save();
        $invoice = $payment->invoice;

        $this->notifier->client($invoice->client, 'payment_rejected', [
            'number' => $invoice->number,
            'amount' => Money::format($payment->amount, $invoice->client->preferredLocale()),
        ], route('portal.invoices.show', $invoice), $reason);

        ActivityLog::billing($invoice, 'payment.rejected', 'Bukti pembayaran '.Money::format($payment->amount)." ditolak: {$reason}", false, $payment);
        $this->changed($invoice);

        return $payment;
    }

    /** Batalkan verifikasi (mis. salah catat / dana tidak masuk). Jurnal pembukuan ikut dibalik. */
    public function reversePayment(Payment $payment, string $reason): Payment
    {
        if ($payment->status !== PaymentStatus::Verified) {
            throw new BillingException('Hanya pembayaran terverifikasi yang bisa dibatalkan.');
        }

        DB::transaction(function () use ($payment, $reason) {
            $payment->forceFill(['status' => PaymentStatus::Rejected, 'rejection_reason' => 'Verifikasi dibatalkan: '.$reason])->save();
            $payment->invoice->recalculate();
        });

        PaymentReversed::dispatch($payment);
        ActivityLog::billing($payment->invoice, 'payment.reversed', "Verifikasi pembayaran {$payment->number} dibatalkan: {$reason}", false, $payment);
        $this->changed($payment->invoice);

        return $payment;
    }

    /** Pengingat otomatis (harian): H-3 jatuh tempo, lalu setiap 7 hari setelah lewat jatuh tempo. @return int jumlah email */
    public function sendReminders(): int
    {
        if (! $this->settings->get('reminders_enabled')) {
            return 0;
        }

        $sent = 0;
        Invoice::query()->outstanding()->with('client')
            ->whereDate('due_date', '<=', today()->addDays(3))
            ->where(fn ($q) => $q->whereNull('last_reminded_at')->orWhere('last_reminded_at', '<=', now()->subDays(7)))
            ->where('sent_at', '<=', now()->subDay())
            ->each(function (Invoice $invoice) use (&$sent) {
                // Sebelum jatuh tempo cukup sekali (H-3); setelahnya mingguan.
                if (! $invoice->isOverdue() && $invoice->last_reminded_at) {
                    return;
                }
                $this->remind($invoice, automatic: true);
                $sent++;
            });

        return $sent;
    }

    // ================================================================ util

    /**
     * Sambungkan penawaran tanpa lead/klien lewat email penerima.
     *
     * @return array{0: ?Lead, 1: ?Client}
     */
    protected function linkByEmail(array $data): array
    {
        $email = Str::lower(trim((string) $data['recipient_email']));

        if ($client = Client::query()->where('email', $email)->first()) {
            return [null, $client];
        }

        $lead = Lead::query()->where('email', $email)
            ->whereNotIn('stage', [LeadStage::Won->value, LeadStage::Lost->value])
            ->latest('id')->first();

        if (! $lead) {
            $lead = Lead::query()->create([
                'name' => $data['recipient_name'] ?? Str::before($email, '@'),
                'email' => $email,
                'company' => $data['recipient_company'] ?? null,
                'source' => 'manual',
                'stage' => LeadStage::Proposal->value,
            ]);
            ActivityLog::lead($lead, 'lead.created', "Lead dibuat dari penawaran untuk {$email}");
            Realtime::defer(new LeadsChanged($lead->id, "Lead baru dari penawaran: {$lead->name}"), 'leads');
        }

        return [$lead, null];
    }

    /** @param  array<string, mixed>  $data */
    protected function newPayment(Invoice $invoice, array $data, Client|User $by, ?UploadedFile $proof): Payment
    {
        $method = PaymentMethod::from($data['method']);
        $payment = new Payment([
            'invoice_id' => $invoice->id,
            'client_id' => $invoice->client_id,
            'amount' => (int) $data['amount'],
            'method' => $method,
            'payment_account_id' => $data['payment_account_id'] ?? null,
            'paid_at' => $data['paid_at'],
            'reference' => $data['reference'] ?? null,
            'notes' => $data['notes'] ?? null,
            'status' => PaymentStatus::Pending,
        ]);
        $payment->submittedBy()->associate($by);

        if ($proof) {
            $extension = strtolower($proof->guessExtension() ?: $proof->getClientOriginalExtension() ?: 'bin');
            $payment->proof_path = $proof->storeAs('payments/'.$invoice->id, Str::random(32).'.'.$extension, Payment::DISK);
            $payment->proof_name = Str::limit($proof->getClientOriginalName(), 200, '');
        }

        $payment->save();

        return $payment;
    }

    /** Hapus file bukti transfer (dipakai saat data klien dihapus). */
    public function deleteProof(Payment $payment): void
    {
        if ($payment->proof_path) {
            Storage::disk(Payment::DISK)->delete($payment->proof_path);
        }
    }

    /** Tarif PPN untuk dokumen: hanya bila PPN diaktifkan di pengaturan, atau mempertahankan tarif lama dokumen. */
    protected function ppnRate(array $data, ?float $current = null): float
    {
        if (! array_key_exists('ppn', $data)) {
            return (float) ($current ?? 0);
        }

        if (! $data['ppn']) {
            return 0.0;
        }

        return $this->settings->ppnEnabled() ? $this->settings->ppnRate() : (float) ($current ?? 0);
    }

    protected function emailInvoice(Invoice $invoice, string $type, ?string $body = null, bool $attach = true): void
    {
        $invoice->loadMissing('client');
        $locale = $invoice->client->preferredLocale();

        $this->notifier->client($invoice->client, $type, [
            'number' => $invoice->number,
            'title' => $invoice->title,
            'total' => Money::format($invoice->total, $locale),
            'balance' => Money::format($invoice->balance(), $locale),
            'due_date' => $invoice->due_date->locale($locale)->translatedFormat('j F Y'),
        ], route('portal.invoices.show', $invoice), $body ?? $invoice->notes, $attach ? ['kind' => 'invoice', 'id' => $invoice->id] : null);
    }

    /** Beri tahu portal klien & back-office yang terbuka (toast hanya untuk pihak lain). */
    protected function changed(Invoice|Quote $document, ?string $adminMessage = null, bool $byClient = false, ?string $clientMessage = null): void
    {
        Realtime::defer(
            new ClientBillingChanged($document->client_id, $adminMessage, $clientMessage, $byClient),
            'billing-'.($document->client_id ?? 'lead'),
        );
    }
}
