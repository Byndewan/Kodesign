<?php

namespace App\Providers;

use App\Events\Billing\InvoiceIssued;
use App\Events\Billing\InvoiceRevised;
use App\Events\Billing\InvoiceVoided;
use App\Events\Billing\PaymentReversed;
use App\Events\Billing\PaymentVerified;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Payment;
use App\Models\ProfitDistribution;
use App\Models\ProfitShare;
use App\Models\ProjectFile;
use App\Models\ProjectMilestone;
use App\Models\ProjectRequest;
use App\Models\ProjectRequestComment;
use App\Models\ProjectTask;
use App\Models\ProjectUpdate;
use App\Models\Quote;
use App\Models\Review;
use App\Models\TaxPeriod;
use App\Models\User;
use App\Sections\SectionRegistry;
use App\Services\Accounting\Ledger;
use App\Services\ImageService;
use App\Services\Settings;
use App\Support\Audit\Audit;
use App\Support\AuthSessions;
use App\Support\ContentCache;
use App\Support\Errors\ErrorReporter;
use App\Support\Locales;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Queue\Events\JobProcessing;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(SectionRegistry::class, fn () => new SectionRegistry(config('codevas.sections', [])));
        $this->app->singleton(Settings::class);
        $this->app->singleton(ImageService::class);
        $this->app->scoped(ContentCache::class);
        // Satu instance per proses: menyimpan kode error per exception (WeakMap) untuk log & tampilan.
        $this->app->singleton(ErrorReporter::class);
    }

    public function boot(): void
    {
        Model::preventLazyLoading(! $this->app->isProduction());

        // `php artisan optimize` saat deploy juga menyegarkan cache HTML situs (template baru langsung tampil).
        $this->optimizes(optimize: 'codevas:refresh-content', clear: 'codevas:refresh-content', key: 'codevas-content');

        // Nama tipe polimorfik yang stabil di database (bukan nama class).
        Relation::enforceMorphMap([
            'user' => User::class,
            'client' => Client::class,
            'lead' => Lead::class,
            'client_project' => ClientProject::class,
            'project_milestone' => ProjectMilestone::class,
            'project_task' => ProjectTask::class,
            'project_request' => ProjectRequest::class,
            'project_request_comment' => ProjectRequestComment::class,
            'project_file' => ProjectFile::class,
            'project_update' => ProjectUpdate::class,
            'quote' => Quote::class,
            'invoice' => Invoice::class,
            'payment' => Payment::class,
            'expense' => Expense::class,
            'tax_period' => TaxPeriod::class,
            'profit_distribution' => ProfitDistribution::class,
            'profit_share' => ProfitShare::class,
            'review' => Review::class,
        ]);

        // Error di proses latar dicatat beserta nama job-nya (Mode Developer).
        Queue::before(fn (JobProcessing $e) => app(ErrorReporter::class)->setJob($e->job->resolveName()));
        Queue::after(fn () => app(ErrorReporter::class)->setJob(null));

        // Setiap login (termasuk lewat "Ingat saya") mengikat sesi ke password saat ini.
        Event::listen(Login::class, fn (Login $e) => AuthSessions::remember(request(), $e->guard, $e->user));

        // Audit log: login tim berhasil / gagal / diblokir.
        Event::listen(Login::class, function (Login $e) {
            if ($e->guard === 'web') {
                Audit::record('auth.login', 'security', $e->user, $e->user->name.' <'.$e->user->email.'>', null, ['remember' => $e->remember]);
            }
        });
        Event::listen(Failed::class, function (Failed $e) {
            if ($e->guard === 'web') {
                Audit::record('auth.failed', 'security', $e->user, null, null, ['email' => Str::limit((string) ($e->credentials['email'] ?? ''), 150), 'account_exists' => $e->user !== null]);
            }
        });
        Event::listen(Lockout::class, function (Lockout $e) {
            if ($e->request->is('admin/*')) {
                Audit::record('auth.lockout', 'security', null, null, null, ['email' => Str::limit((string) $e->request->input('email'), 150)]);
            }
        });

        // Pembukuan otomatis: setiap kejadian tagihan langsung dijurnal (idempoten).
        Event::listen(InvoiceIssued::class, fn (InvoiceIssued $e) => app(Ledger::class)->syncInvoice($e->invoice));
        Event::listen(InvoiceRevised::class, fn (InvoiceRevised $e) => app(Ledger::class)->syncInvoice($e->invoice));
        Event::listen(InvoiceVoided::class, fn (InvoiceVoided $e) => app(Ledger::class)->syncInvoice($e->invoice));
        Event::listen(PaymentVerified::class, fn (PaymentVerified $e) => app(Ledger::class)->syncPayment($e->payment));
        Event::listen(PaymentReversed::class, fn (PaymentReversed $e) => app(Ledger::class)->syncPayment($e->payment));

        // Production dengan APP_URL https → semua URL (link email, signed URL, aset) selalu https.
        if ($this->app->isProduction() && str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }

        Route::pattern('locale', Locales::pattern());

        // Default {locale} untuk semua URL (di-override per request oleh middleware SetLocale),
        // sehingga route('home') aman dipanggil di mana pun, termasuk halaman error & console.
        URL::defaults(['locale' => Locales::default()]);

        Paginator::defaultView('partials.pagination');

        RateLimiter::for('contact', fn (Request $request) => [
            Limit::perMinute(3)->by('contact:'.$request->ip()),
            Limit::perDay(20)->by('contact-day:'.$request->ip()),
        ]);

        RateLimiter::for('browser-errors', fn (Request $request) => [
            Limit::perMinute(20)->by('browser-errors:'.$request->ip()),
            Limit::perDay(300)->by('browser-errors-day:'.$request->ip()),
        ]);
        RateLimiter::for('chat-start', fn (Request $request) => [
            Limit::perMinute(5)->by('chat-start:'.$request->ip()),
            Limit::perDay(30)->by('chat-start-day:'.$request->ip()),
        ]);
        RateLimiter::for('chat-send', fn (Request $request) => Limit::perMinute(30)->by('chat-send:'.$request->ip()));
        RateLimiter::for('chat-read', fn (Request $request) => Limit::perMinute(120)->by('chat-read:'.$request->ip()));
        RateLimiter::for('chat-admin', fn (Request $request) => Limit::perMinute(120)->by('chat-admin:'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('realtime-auth', fn (Request $request) => Limit::perMinute(60)->by('rt-auth:'.$request->ip()));

        RateLimiter::for('portal-login', fn (Request $request) => [
            Limit::perMinute(6)->by('portal-login:'.$request->ip()),
            Limit::perMinute(4)->by('portal-login-email:'.strtolower((string) $request->input('email'))),
        ]);
        // Login tim: per IP & per email (di samping kunci email+IP di AuthController).
        // Banjir request login dari satu IP (semua percobaan dihitung). Batas per email yang
        // hanya menghitung percobaan gagal ada di Admin\AuthController.
        RateLimiter::for('admin-login', fn (Request $request) => Limit::perMinute(20)->by('admin-login-ip:'.$request->ip()));
        RateLimiter::for('portal-actions', fn (Request $request) => Limit::perMinute(30)->by('portal-act:'.($request->user('client')?->id ?? $request->ip())));

        RateLimiter::for('uploads', fn (Request $request) => Limit::perMinute(60)->by('upload:'.($request->user()?->id ?? $request->ip())));

        // Settings dimuat lazy (query pertama kali saat dipakai), aman dibagikan ke semua view.
        View::share('settings', $this->app->make(Settings::class));

    }
}
