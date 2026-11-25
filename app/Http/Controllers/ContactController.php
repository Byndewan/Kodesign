<?php

namespace App\Http\Controllers;

use App\Events\AdminDataChanged;
use App\Mail\NewContactMessage;
use App\Models\ContactMessage;
use App\Realtime\Realtime;
use App\Services\Business\LeadService;
use App\Services\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ContactController extends Controller
{
    public function store(Request $request, Settings $settings): RedirectResponse
    {
        $back = $this->backUrl();

        // Anti-bot: kolom jebakan terisi, atau form dikirim < 2 detik setelah tampil (dihitung di browser).
        // Pura-pura sukses, tapi dicatat sebagai peringatan agar pengunjung asli yang tersaring terlihat.
        $elapsed = $request->input('elapsed');
        $reason = match (true) {
            filled($request->input('company_website')) => 'kolom jebakan terisi',
            is_numeric($elapsed) && (int) $elapsed < 2000 => 'terkirim '.(int) $elapsed.' ms setelah form tampil',
            default => null,
        };
        if ($reason) {
            Log::warning("Form kontak ditolak sebagai bot ({$reason}).", ['ip' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 200)]);

            return redirect()->to($back)->with('contact_success', true);
        }

        $validator = Validator::make($request->all(), [
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50', 'regex:/^[0-9+()\-\s]*$/'],
            'subject' => ['nullable', 'string', 'max:200'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
        ], [], [
            'name' => __('site.contact.name'),
            'email' => __('site.contact.email'),
            'phone' => __('site.contact.phone'),
            'subject' => __('site.contact.subject'),
            'message' => __('site.contact.message'),
        ]);

        if ($validator->fails()) {
            return redirect()->to($back)->withErrors($validator, 'contact')->withInput();
        }

        $message = ContactMessage::query()->create($validator->validated() + [
            'locale' => app()->getLocale(),
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 490, ''),
        ]);

        Realtime::defer(new AdminDataChanged('messages', 'Pesan masuk dari '.$message->name));
        rescue(fn () => app(LeadService::class)->fromContact($message));

        $email = $settings->get('contact.email');

        if ($settings->get('contact.notify') && filter_var($email, FILTER_VALIDATE_EMAIL)) {
            try {
                Mail::to($email)->send(new NewContactMessage($message));
            } catch (Throwable $e) {
                // Pesan sudah tersimpan di admin; kegagalan email tidak boleh mengganggu pengunjung.
                Log::warning('Gagal mengirim email notifikasi kontak: '.$e->getMessage());
            }
        }

        return redirect()->to($back)->with('contact_success', true);
    }

    /** Kembali ke halaman asal (hanya URL situs ini) dan scroll ke form. */
    protected function backUrl(): string
    {
        $previous = url()->previous();
        $base = rtrim(url('/'), '/');

        if (! str_starts_with($previous, $base) || str_contains($previous, '/contact')) {
            $previous = route('home');
        }

        return Str::before($previous, '#').'#contact';
    }
}
