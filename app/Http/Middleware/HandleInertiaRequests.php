<?php

namespace App\Http\Middleware;

use App\Enums\LeadStage;
use App\Enums\PaymentStatus;
use App\Models\ChatConversation;
use App\Models\ContactMessage;
use App\Models\ErrorGroup;
use App\Models\Lead;
use App\Models\Payment;
use App\Realtime\Realtime;
use App\Services\Settings;
use App\Support\Errors\ComponentWatch;
use App\Support\Errors\ErrorResponder;
use App\Support\Locales;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Middleware;

/** Data bersama untuk aplikasi Inertia: back-office (/app) & portal klien (/portal). */
class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'inertia';

    public function share(Request $request): array
    {
        $settings = app(Settings::class);
        $area = $request->is('portal', 'portal/*') ? 'portal' : 'app';

        return [
            ...parent::share($request),
            'area' => $area,
            'site' => fn () => [
                'name' => $settings->siteName(),
                'logo' => $settings->logoUrl(),
                'logo_dark' => $settings->logoUrl(true),
                'home' => route('home'),
            ],
            'auth' => fn () => $area === 'portal'
                ? ['client' => $request->user('client')?->only(['id', 'name', 'email', 'company', 'locale'])]
                : ['user' => $request->user('web')?->only(['id', 'name', 'email', 'role'])],
            // Hak akses per peran (menu & tombol); server tetap menegakkan lewat middleware "role".
            'can' => fn () => $area === 'app' && $request->user('web') ? [
                'finance' => $request->user('web')->canManageFinance(),
                'founder' => $request->user('web')->isFounder(),
                'developer' => $request->user('web')->isDeveloper(),
            ] : null,
            // "id" unik per flash: reload parsial tidak menampilkan toast yang sama dua kali.
            // error_ref = error teknis: kode referensi + tombol salin/WhatsApp (tanpa detail teknis).
            'flash' => function () use ($request) {
                $flash = ['success' => $request->session()->get('status'), 'error' => $request->session()->get('error')];
                $code = $request->session()->get('error_code');

                return $flash + [
                    'error_ref' => $code ? ErrorResponder::reference($code) : null,
                    'id' => array_filter($flash) ? (string) Str::ulid() : null,
                ];
            },
            // Mode "Lihat sebagai klien" tidak membuka koneksi realtime atas nama klien.
            'realtime' => fn () => $request->attributes->has('view_as') ? null : Realtime::clientConfig(),
            'viewAs' => fn () => $request->attributes->get('view_as'),
            'locale' => fn () => app()->getLocale(),
            // Teks antarmuka portal (bilingual), dikirim sekali saja per kunjungan.
            'i18n' => $area === 'portal'
                ? Inertia::once(fn () => trans('portal'))
                : null,
            // Bahasa konten untuk form CMS (field multi-bahasa).
            'cms' => $area === 'app'
                ? fn () => [
                    'locales' => collect(Locales::all())->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values()->all(),
                    'defaultLocale' => Locales::default(),
                ]
                : null,
            'counts' => $area === 'app' && $request->user()
                ? fn () => [
                    'chats' => ChatConversation::query()->unreadForAdmin()->count(),
                    'messages' => ContactMessage::query()->unread()->count(),
                    'leads' => Lead::query()->where('stage', LeadStage::New->value)->count(),
                    'payments' => Payment::query()->where('status', PaymentStatus::Pending->value)->count(),
                    // Jenis error yang belum ditangani (badge menu Mode Developer).
                    'errors' => $request->user('web')?->isDeveloper() ? ErrorGroup::query()->where('status', 'new')->count() : 0,
                ]
                : null,
            // Komponen latar belakang yang mati > 15 menit (banner untuk developer).
            'systemDown' => $area === 'app' && $request->user('web')?->isDeveloper()
                ? fn () => array_values(ComponentWatch::current())
                : null,
        ];
    }
}
