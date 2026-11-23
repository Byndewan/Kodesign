<?php

namespace App\Services\Billing;

use App\Models\Setting;
use App\Services\Settings;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan tagihan & pajak (disimpan di tabel settings, key "billing").
 *
 * Pajak (usaha belum PKP):
 * - PPh Final 0,5% (PP 55/2022) — dicatat di pembukuan dari omzet bruto, bukan ditagihkan ke klien.
 * - PPh 23 (2%) — dipotong klien badan saat membayar; dipilih per pembayaran.
 * - PPN — opsional & nonaktif secara default (aktifkan hanya jika sudah PKP).
 */
class BillingSettings
{
    public const KEY = 'billing';

    protected ?array $values = null;

    public function __construct(protected Settings $settings) {}

    /** @return array<string, mixed> */
    public function defaults(): array
    {
        return [
            'company_name' => $this->settings->siteName(),
            'company_address' => '',
            'company_phone' => '',
            'company_email' => (string) $this->settings->get('contact.email', ''),
            'company_npwp' => '',
            'invoice_prefix' => 'INV',
            'quote_prefix' => 'QUO',
            'receipt_prefix' => 'KW',
            'due_days' => 14,
            'quote_valid_days' => 14,
            'terms_id' => "Pembayaran melalui transfer ke rekening yang tercantum. Mohon unggah bukti pembayaran di portal klien atau balas email ini.\nInvoice ini sah tanpa tanda tangan basah.",
            'terms_en' => "Payment by transfer to the account listed. Please upload the proof of payment in the client portal or reply to this email.\nThis invoice is valid without a wet signature.",
            'quote_terms_id' => "Harga belum termasuk biaya pihak ketiga (domain, hosting, lisensi) kecuali disebutkan.\nPembayaran: DP 50% sebelum pengerjaan dimulai, pelunasan saat serah terima.\nRevisi minor termasuk; perubahan ruang lingkup dihitung terpisah.",
            'quote_terms_en' => "Prices exclude third-party costs (domain, hosting, licenses) unless stated.\nPayment: 50% down payment before work starts, the balance on handover.\nMinor revisions included; scope changes are quoted separately.",
            'signer_name' => '',
            'signer_title' => 'Founder',
            'ppn_enabled' => false,
            'ppn_rate' => 11,
            'pph23_rate' => 2,
            'pph_final_rate' => 0.5,
            'reminders_enabled' => true,
            // Pembukuan & pajak
            'pph_final_basis' => 'cash', // cash = saat uang diterima | accrual = saat invoice terbit
            'pph_final_threshold' => 0, // isi 500000000 untuk WP orang pribadi (omzet s.d. Rp 500 jt/tahun bebas PPh)
            'lock_date' => null, // jurnal s.d. tanggal ini dikunci
        ];
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        if ($this->values !== null) {
            return $this->values;
        }

        $stored = Cache::rememberForever('kodesign.billing', fn () => Setting::query()->where('key', self::KEY)->value('value') ?? []);

        return $this->values = array_merge($this->defaults(), is_array($stored) ? array_filter($stored, fn ($v) => $v !== null) : []);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->all()[$key] ?? $default;
    }

    /** @param  array<string, mixed>  $values */
    public function save(array $values): void
    {
        $data = array_intersect_key($values, $this->defaults());
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $data]);
        Cache::forget('kodesign.billing');
        $this->values = null;
    }

    public function ppnEnabled(): bool
    {
        return (bool) $this->get('ppn_enabled');
    }

    /** Tarif PPN yang boleh dipakai (0 bila PPN dinonaktifkan). */
    public function ppnRate(): float
    {
        return $this->ppnEnabled() ? (float) $this->get('ppn_rate') : 0.0;
    }

    public function pph23Rate(): float
    {
        return (float) $this->get('pph23_rate');
    }

    public function terms(string $locale): string
    {
        return (string) $this->get($locale === 'en' ? 'terms_en' : 'terms_id');
    }

    public function quoteTerms(string $locale): string
    {
        return (string) $this->get($locale === 'en' ? 'quote_terms_en' : 'quote_terms_id');
    }

    /** Identitas perusahaan untuk kop dokumen. */
    public function company(): array
    {
        return [
            'name' => $this->get('company_name') ?: $this->settings->siteName(),
            'address' => $this->get('company_address'),
            'phone' => $this->get('company_phone'),
            'email' => $this->get('company_email'),
            'npwp' => $this->get('company_npwp'),
            'signer_name' => $this->get('signer_name'),
            'signer_title' => $this->get('signer_title'),
        ];
    }
}
