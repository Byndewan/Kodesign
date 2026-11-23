<?php

namespace App\Http\Controllers\App;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\PaymentAccount;
use App\Services\Accounting\Ledger;
use App\Services\Billing\BillingSettings;
use App\Support\PresentBilling;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Pengaturan → Tagihan & pajak: identitas perusahaan, penomoran, pajak, rekening/e-wallet/QRIS. */
class BillingSettingsController extends Controller
{
    public function __construct(protected BillingSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('App/Settings/Billing', [
            'settings' => $this->settings->all(),
            'accounts' => PaymentAccount::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn ($a) => PresentBilling::account($a))->all(),
            'methods' => PaymentMethod::options(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:150'],
            'company_address' => ['nullable', 'string', 'max:500'],
            'company_phone' => ['nullable', 'string', 'max:40'],
            'company_email' => ['nullable', 'email', 'max:255'],
            'company_npwp' => ['nullable', 'string', 'max:30'],
            'invoice_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'quote_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'receipt_prefix' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9]+$/'],
            'due_days' => ['required', 'integer', 'min:0', 'max:365'],
            'quote_valid_days' => ['required', 'integer', 'min:1', 'max:365'],
            'terms_id' => ['nullable', 'string', 'max:5000'],
            'terms_en' => ['nullable', 'string', 'max:5000'],
            'quote_terms_id' => ['nullable', 'string', 'max:5000'],
            'quote_terms_en' => ['nullable', 'string', 'max:5000'],
            'signer_name' => ['nullable', 'string', 'max:120'],
            'signer_title' => ['nullable', 'string', 'max:120'],
            'ppn_enabled' => ['boolean'],
            'ppn_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pph23_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'pph_final_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'reminders_enabled' => ['boolean'],
        ], [], [
            'invoice_prefix' => 'prefix invoice',
            'quote_prefix' => 'prefix penawaran',
            'receipt_prefix' => 'prefix kwitansi',
        ]);

        $data['ppn_enabled'] = $request->boolean('ppn_enabled');
        $data['reminders_enabled'] = $request->boolean('reminders_enabled');
        $data['invoice_prefix'] = strtoupper($data['invoice_prefix']);
        $data['quote_prefix'] = strtoupper($data['quote_prefix']);
        $data['receipt_prefix'] = strtoupper($data['receipt_prefix']);

        $this->settings->save($data);

        return back()->with('status', 'Pengaturan tagihan disimpan.');
    }

    public function storeAccount(Request $request): RedirectResponse
    {
        $data = $this->validateAccount($request, null);
        $account = new PaymentAccount($data);
        $account->sort_order = (int) PaymentAccount::query()->max('sort_order') + 1;
        $this->storeQris($request, $account);
        $account->save();
        app(Ledger::class)->ledgerFor($account);

        return back()->with('status', 'Rekening ditambahkan.');
    }

    public function updateAccount(Request $request, PaymentAccount $account): RedirectResponse
    {
        $account->fill($this->validateAccount($request, $account));
        $this->storeQris($request, $account);
        $account->save();

        return back()->with('status', 'Rekening disimpan.');
    }

    public function destroyAccount(PaymentAccount $account): RedirectResponse
    {
        // Rekening yang pernah dipakai tidak dihapus (riwayat pembayaran tetap utuh) — cukup dinonaktifkan.
        if (Payment::query()->where('payment_account_id', $account->id)->exists()) {
            $account->forceFill(['is_active' => false])->save();

            return back()->with('status', 'Rekening sudah pernah dipakai, jadi dinonaktifkan (tidak dihapus).');
        }

        if ($account->qris_path) {
            Storage::disk(PaymentAccount::DISK)->delete($account->qris_path);
        }
        $account->delete();

        return back()->with('status', 'Rekening dihapus.');
    }

    protected function validateAccount(Request $request, ?PaymentAccount $account): array
    {
        $type = $request->input('type');

        $data = $request->validate([
            'type' => ['required', Rule::enum(PaymentMethod::class)],
            'provider' => ['required', 'string', 'max:60'],
            'account_name' => [$type === PaymentMethod::Qris->value ? 'nullable' : 'required', 'nullable', 'string', 'max:120'],
            'account_number' => [$type === PaymentMethod::Qris->value ? 'nullable' : 'required', 'nullable', 'string', 'max:60'],
            'instructions' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
            'qris' => [
                $type === PaymentMethod::Qris->value && ! $account?->qris_path ? 'required' : 'nullable',
                'image', 'mimes:png,jpg,jpeg', 'max:4096',
            ],
        ], [], ['provider' => 'nama bank / e-wallet', 'account_name' => 'atas nama', 'account_number' => 'nomor rekening', 'qris' => 'gambar QRIS']);

        unset($data['qris']);
        $data['is_active'] = $request->boolean('is_active', true);

        return $data;
    }

    protected function storeQris(Request $request, PaymentAccount $account): void
    {
        if (! $request->hasFile('qris')) {
            return;
        }

        $old = $account->qris_path;
        $file = $request->file('qris');
        $account->qris_path = $file->storeAs('payment', 'qris-'.Str::random(20).'.'.strtolower($file->guessExtension() ?: 'png'), PaymentAccount::DISK);

        if ($old) {
            Storage::disk(PaymentAccount::DISK)->delete($old);
        }
    }
}
