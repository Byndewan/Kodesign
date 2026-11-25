<?php

namespace App\Mail;

use App\Mail\Concerns\TracksDelivery;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Quote;
use App\Services\Billing\PdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Email ke klien (undangan, update progress, minta persetujuan, status permintaan, tagihan, dll).
 * Teks dibuat dari kunci terjemahan lang/{locale}/portal.php → mail.{type}.
 */
class ClientNotification extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels, TracksDelivery;

    /** Jenis email berisi link rahasia (aktivasi akun, reset password): tidak disimpan untuk dikirim ulang. */
    private const SECRET_TYPES = ['invite', 'reset'];

    /**
     * @param  array<string, mixed>  $params  parameter terjemahan (:name, :project, …)
     * @param  string|null  $body  isi bebas (mis. teks update dari tim), ditampilkan apa adanya (di-escape)
     * @param  array{kind: 'invoice'|'quote'|'receipt', id: int}|null  $pdf  lampiran PDF, dibuat saat email dikirim (di queue)
     */
    public function __construct(
        public string $type,
        public array $params,
        public string $actionUrl,
        public ?string $body = null,
        string $locale = 'id',
        public ?array $pdf = null,
    ) {
        $this->locale($locale);
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: __("portal.mail.{$this->type}.subject", $this->params));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.portal.client', text: 'mail.portal.client-text');
    }

    public function resendable(): bool
    {
        return ! in_array($this->type, self::SECRET_TYPES, true);
    }

    public function mailLogType(): ?string
    {
        return $this->type;
    }

    /** @return list<Attachment> */
    public function attachments(): array
    {
        if (! $this->pdf) {
            return [];
        }

        $document = match ($this->pdf['kind']) {
            'invoice' => Invoice::query()->find($this->pdf['id']),
            'quote' => Quote::query()->find($this->pdf['id']),
            'receipt' => Payment::query()->find($this->pdf['id']),
            default => null,
        };

        if (! $document) {
            return [];
        }

        $renderer = app(PdfRenderer::class);
        $locale = $this->locale ?? 'id';

        return [
            Attachment::fromData(fn () => match (true) {
                $document instanceof Invoice => $renderer->invoice($document, $locale),
                $document instanceof Quote => $renderer->quote($document, $locale),
                default => $renderer->receipt($document, $locale),
            }, $renderer->filename($document))->withMime('application/pdf'),
        ];
    }
}
