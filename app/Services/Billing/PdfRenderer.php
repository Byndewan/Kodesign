<?php

namespace App\Services\Billing;

use App\Enums\PaymentMethod;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Models\Quote;
use App\Services\Settings;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/** PDF penawaran, invoice, dan kwitansi — dalam bahasa penerima. */
class PdfRenderer
{
    public function __construct(protected BillingSettings $billing, protected Settings $settings) {}

    public function invoice(Invoice $invoice, ?string $locale = null): string
    {
        $invoice->loadMissing(['client', 'project']);
        $locale ??= $invoice->client->preferredLocale();

        return $this->render('pdf.invoice', $locale, [
            'invoice' => $invoice,
            'accounts' => $invoice->status->isOutstanding() || $invoice->status->value === 'draft'
                ? PaymentAccount::query()->active()->get()
                : collect(),
        ]);
    }

    public function quote(Quote $quote, ?string $locale = null): string
    {
        return $this->render('pdf.quote', $locale ?? $quote->locale, ['quote' => $quote]);
    }

    public function receipt(Payment $payment, ?string $locale = null): string
    {
        $payment->loadMissing(['invoice.project', 'client', 'account']);
        $locale ??= $payment->client->preferredLocale();

        return $this->render('pdf.receipt', $locale, ['payment' => $payment, 'invoice' => $payment->invoice]);
    }

    public function filename(Invoice|Quote|Payment $document): string
    {
        $number = $document instanceof Payment ? ($document->number ?? 'pending-'.$document->id) : $document->displayNumber();

        return str_replace(['/', '\\'], '-', $number).'.pdf';
    }

    /** @param  array<string, mixed>  $data */
    protected function render(string $view, string $locale, array $data): string
    {
        $previous = app()->getLocale();
        app()->setLocale($locale);

        try {
            return Pdf::loadView($view, $data + [
                'locale' => $locale,
                'company' => $this->billing->company(),
                'logo' => $this->logoDataUri(),
                'brand' => $this->settings->brandColor(),
            ])
                ->setPaper('a4')
                ->setOption(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false, 'dpi' => 96])
                ->output();
        } finally {
            app()->setLocale($previous);
        }
    }

    /** Logo sebagai data URI (PNG/JPG/GIF) — tidak bergantung pada akses file/jaringan dompdf. */
    protected function logoDataUri(): ?string
    {
        $uploaded = $this->settings->get('general.logo');
        $path = $uploaded && Storage::disk(config('kodesign.uploads.disk'))->exists($uploaded)
            ? Storage::disk(config('kodesign.uploads.disk'))->path($uploaded)
            : public_path((string) config('kodesign.logo'));

        return static::imageDataUri($path);
    }

    public static function imageDataUri(?string $path): ?string
    {
        if (! $path || ! is_file($path)) {
            return null;
        }

        $mime = match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            'gif' => 'image/gif',
            default => null,
        };

        return $mime ? 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($path)) : null;
    }

    /** Ringkasan rekening untuk dokumen. */
    public static function accountLines(PaymentAccount $account, string $locale): array
    {
        return [
            'type' => trans('billing.method.'.$account->type->value, [], $locale),
            'provider' => $account->provider,
            'number' => $account->account_number,
            'name' => $account->account_name,
            'qris' => $account->type === PaymentMethod::Qris ? static::imageDataUri($account->qrisFile()) : null,
        ];
    }
}
