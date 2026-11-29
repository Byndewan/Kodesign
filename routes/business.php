<?php

use App\Http\Controllers\App as Back;
use App\Http\Controllers\App\BookkeepingController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\PaymentProofController;
use App\Http\Controllers\Portal;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Back-office bisnis (/app) — founder
|--------------------------------------------------------------------------
*/
Route::prefix('app')->name('app.')->middleware(['admin.locale', 'auth:web', 'active', 'inertia'])->group(function () {
    Route::get('/', Back\DashboardController::class)->name('dashboard');

    // CRM / pipeline
    Route::get('leads', [Back\LeadController::class, 'index'])->name('leads.index');
    Route::post('leads', [Back\LeadController::class, 'store'])->name('leads.store');
    Route::get('leads/{lead}', [Back\LeadController::class, 'show'])->name('leads.show');
    Route::put('leads/{lead}', [Back\LeadController::class, 'update'])->name('leads.update');
    Route::post('leads/{lead}/move', [Back\LeadController::class, 'move'])->name('leads.move');
    Route::post('leads/{lead}/convert', [Back\LeadController::class, 'convert'])->name('leads.convert');
    Route::delete('leads/{lead}', [Back\LeadController::class, 'destroy'])->name('leads.destroy');
    Route::post('leads/from-chat/{conversation:public_id}', [Back\LeadController::class, 'fromChat'])->name('leads.from-chat');

    // Klien
    Route::get('clients', [Back\ClientController::class, 'index'])->name('clients.index');
    Route::get('clients/{client}', [Back\ClientController::class, 'show'])->name('clients.show');
    Route::put('clients/{client}', [Back\ClientController::class, 'update'])->name('clients.update');
    Route::post('clients/{client}/invite', [Back\ClientController::class, 'invite'])->name('clients.invite');
    Route::delete('clients/{client}', [Back\ClientController::class, 'destroy'])->name('clients.destroy');

    // Project
    Route::get('projects', [Back\ProjectController::class, 'index'])->name('projects.index');
    Route::post('projects', [Back\ProjectController::class, 'store'])->name('projects.store');
    Route::get('projects/{project}', [Back\ProjectController::class, 'show'])->name('projects.show');
    Route::put('projects/{project}', [Back\ProjectController::class, 'update'])->name('projects.update');
    Route::delete('projects/{project}', [Back\ProjectController::class, 'destroy'])->name('projects.destroy');
    Route::post('projects/{project}/updates', [Back\ProjectController::class, 'postUpdate'])->name('projects.updates.store');
    Route::post('projects/{project}/sync-sheet', [Back\ProjectController::class, 'syncSheet'])->name('projects.sync-sheet');
    Route::post('projects/{project}/publish', [Back\ProjectController::class, 'publish'])->name('projects.publish');

    Route::post('projects/{project}/milestones', [Back\MilestoneController::class, 'store'])->name('milestones.store');
    Route::post('projects/{project}/milestones/reorder', [Back\MilestoneController::class, 'reorder'])->name('milestones.reorder');
    Route::put('milestones/{milestone}', [Back\MilestoneController::class, 'update'])->name('milestones.update');
    Route::delete('milestones/{milestone}', [Back\MilestoneController::class, 'destroy'])->name('milestones.destroy');

    Route::post('projects/{project}/tasks', [Back\TaskController::class, 'store'])->name('tasks.store');
    Route::put('tasks/{task}', [Back\TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [Back\TaskController::class, 'destroy'])->name('tasks.destroy');

    Route::post('projects/{project}/requests', [Back\RequestController::class, 'store'])->name('requests.store');
    Route::put('requests/{projectRequest}/status', [Back\RequestController::class, 'status'])->name('requests.status');
    Route::post('requests/{projectRequest}/comments', [Back\RequestController::class, 'comment'])->name('requests.comment');

    Route::post('projects/{project}/files', [Back\FileController::class, 'store'])->name('files.store');
    Route::patch('files/{file}', [Back\FileController::class, 'update'])->name('files.update');
    Route::delete('files/{file}', [Back\FileController::class, 'destroy'])->name('files.destroy');

    // Hanya founder & admin: data keuangan
    Route::middleware('role:founder,admin')->group(function () {
        // Keuangan: penawaran, invoice, pembayaran
        Route::get('quotes', [Back\QuoteController::class, 'index'])->name('quotes.index');
        Route::get('quotes/create', [Back\QuoteController::class, 'create'])->name('quotes.create');
        Route::post('quotes', [Back\QuoteController::class, 'store'])->name('quotes.store');
        Route::get('quotes/{quote}', [Back\QuoteController::class, 'show'])->name('quotes.show');
        Route::get('quotes/{quote}/edit', [Back\QuoteController::class, 'edit'])->name('quotes.edit');
        Route::put('quotes/{quote}', [Back\QuoteController::class, 'update'])->name('quotes.update');
        Route::delete('quotes/{quote}', [Back\QuoteController::class, 'destroy'])->name('quotes.destroy');
        Route::post('quotes/{quote}/send', [Back\QuoteController::class, 'send'])->name('quotes.send');
        Route::post('quotes/{quote}/respond', [Back\QuoteController::class, 'respond'])->name('quotes.respond');
        Route::post('quotes/{quote}/duplicate', [Back\QuoteController::class, 'duplicate'])->name('quotes.duplicate');
        Route::post('quotes/{quote}/invoice', [Back\InvoiceController::class, 'fromQuote'])->name('quotes.invoice');
        Route::get('quotes/{quote}/pdf', [Back\QuoteController::class, 'pdf'])->name('quotes.pdf');

        Route::get('invoices', [Back\InvoiceController::class, 'index'])->name('invoices.index');
        Route::get('invoices/create', [Back\InvoiceController::class, 'create'])->name('invoices.create');
        Route::post('invoices', [Back\InvoiceController::class, 'store'])->name('invoices.store');
        Route::get('invoices/{invoice}', [Back\InvoiceController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/edit', [Back\InvoiceController::class, 'edit'])->name('invoices.edit');
        Route::put('invoices/{invoice}', [Back\InvoiceController::class, 'update'])->name('invoices.update');
        Route::delete('invoices/{invoice}', [Back\InvoiceController::class, 'destroy'])->name('invoices.destroy');
        Route::post('invoices/{invoice}/issue', [Back\InvoiceController::class, 'issue'])->name('invoices.issue');
        Route::post('invoices/{invoice}/remind', [Back\InvoiceController::class, 'remind'])->name('invoices.remind');
        Route::post('invoices/{invoice}/void', [Back\InvoiceController::class, 'void'])->name('invoices.void');
        Route::post('invoices/{invoice}/duplicate', [Back\InvoiceController::class, 'duplicate'])->name('invoices.duplicate');
        Route::get('invoices/{invoice}/pdf', [Back\InvoiceController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/payments', [Back\PaymentController::class, 'store'])->middleware('throttle:uploads')->name('invoices.payments.store');
        Route::post('projects/{project}/installments', [Back\InvoiceController::class, 'installments'])->name('projects.installments');

        Route::get('payments', [Back\PaymentController::class, 'index'])->name('payments.index');
        Route::post('payments/{payment}/verify', [Back\PaymentController::class, 'verify'])->name('payments.verify');
        Route::post('payments/{payment}/reject', [Back\PaymentController::class, 'reject'])->name('payments.reject');
        Route::post('payments/{payment}/reverse', [Back\PaymentController::class, 'reverse'])->name('payments.reverse');
        Route::get('payments/{payment}/receipt', [Back\PaymentController::class, 'receipt'])->name('payments.receipt');

        // Pembukuan
        Route::prefix('accounting')->name('accounting.')->group(function () {
            Route::get('/', [Back\AccountingController::class, 'dashboard'])->name('dashboard');
            Route::get('reports', [Back\AccountingController::class, 'reports'])->name('reports');
            Route::get('ledger', [Back\AccountingController::class, 'ledger'])->name('ledger');
            Route::get('export', [Back\AccountingController::class, 'export'])->name('export');

            Route::get('expenses', [BookkeepingController::class, 'expenses'])->name('expenses.index');
            Route::post('expenses', [BookkeepingController::class, 'saveExpense'])->middleware('throttle:uploads')->name('expenses.store');
            // POST (bukan PUT) karena bisa membawa file nota.
            Route::post('expenses/{expense}', [BookkeepingController::class, 'updateExpense'])->middleware('throttle:uploads')->name('expenses.update');
            Route::delete('expenses/{expense}', [BookkeepingController::class, 'destroyExpense'])->name('expenses.destroy');

            Route::get('journals', [BookkeepingController::class, 'journals'])->name('journals.index');
            Route::post('journals', [BookkeepingController::class, 'storeJournal'])->name('journals.store');
            Route::post('journals/{entry}/reverse', [BookkeepingController::class, 'reverseJournal'])->name('journals.reverse');

            Route::get('accounts', [BookkeepingController::class, 'accounts'])->name('accounts.index');
            Route::post('accounts', [BookkeepingController::class, 'storeAccount'])->name('accounts.store');
            Route::put('accounts/{account}', [BookkeepingController::class, 'updateAccount'])->name('accounts.update');
            Route::delete('accounts/{account}', [BookkeepingController::class, 'destroyAccount'])->name('accounts.destroy');
            Route::put('lock', [BookkeepingController::class, 'lock'])->name('lock');

            Route::get('tax', [BookkeepingController::class, 'tax'])->name('tax');
            Route::put('tax/settings', [BookkeepingController::class, 'taxSettings'])->name('tax.settings');
            Route::post('tax/accrue', [BookkeepingController::class, 'accrueTax'])->name('tax.accrue');
            Route::post('tax/{period}/pay', [BookkeepingController::class, 'payTax'])->name('tax.pay');
            Route::delete('tax/{period}/pay', [BookkeepingController::class, 'cancelTaxPayment'])->name('tax.unpay');
        });

        // Invoice berulang & ulasan klien
        Route::get('recurring', [Back\RecurringInvoiceController::class, 'index'])->name('recurring.index');
        Route::post('recurring', [Back\RecurringInvoiceController::class, 'store'])->name('recurring.store');
        Route::put('recurring/{recurring}', [Back\RecurringInvoiceController::class, 'update'])->name('recurring.update');
        Route::post('recurring/{recurring}/toggle', [Back\RecurringInvoiceController::class, 'toggle'])->name('recurring.toggle');
        Route::post('recurring/{recurring}/issue', [Back\RecurringInvoiceController::class, 'issueNow'])->name('recurring.issue');
        Route::delete('recurring/{recurring}', [Back\RecurringInvoiceController::class, 'destroy'])->name('recurring.destroy');
    });

    Route::get('reviews', [Back\ReviewController::class, 'index'])->name('reviews.index');
    Route::post('reviews/{review}/publish', [Back\ReviewController::class, 'publish'])->name('reviews.publish');
    Route::post('reviews/{review}/hide', [Back\ReviewController::class, 'hide'])->name('reviews.hide');
    Route::post('projects/{project}/review-request', [Back\ReviewController::class, 'request'])->name('reviews.request');

    // Hanya founder: bagi hasil
    Route::middleware('role:founder')->group(function () {
        // Bagi hasil
        Route::prefix('profit')->name('profit.')->group(function () {
            Route::get('/', [Back\ProfitSharingController::class, 'index'])->name('index');
            Route::get('preview', [Back\ProfitSharingController::class, 'preview'])->name('preview');
            Route::post('/', [Back\ProfitSharingController::class, 'store'])->name('store');
            Route::get('{distribution}', [Back\ProfitSharingController::class, 'show'])->whereNumber('distribution')->name('show');
            Route::post('{distribution}/approve', [Back\ProfitSharingController::class, 'approve'])->name('approve');
            Route::post('{distribution}/cancel', [Back\ProfitSharingController::class, 'cancel'])->name('cancel');
            Route::post('shares/{share}/pay', [Back\ProfitSharingController::class, 'pay'])->name('shares.pay');
            Route::delete('shares/{share}/pay', [Back\ProfitSharingController::class, 'unpay'])->name('shares.unpay');
            Route::post('schemes', [Back\ProfitSharingController::class, 'storeScheme'])->name('schemes.store');
            Route::put('schemes/{scheme}', [Back\ProfitSharingController::class, 'updateScheme'])->name('schemes.update');
            Route::delete('schemes/{scheme}', [Back\ProfitSharingController::class, 'destroyScheme'])->name('schemes.destroy');
        });
    });

    // Hanya founder & admin: pengaturan tagihan & integrasi
    Route::middleware('role:founder,admin')->group(function () {
        Route::get('settings/billing', [Back\BillingSettingsController::class, 'edit'])->name('billing.edit');
        Route::put('settings/billing', [Back\BillingSettingsController::class, 'update'])->name('billing.update');
        Route::post('settings/billing/accounts', [Back\BillingSettingsController::class, 'storeAccount'])->name('billing.accounts.store');
        // POST (bukan PUT) karena bisa membawa file QRIS.
        Route::post('settings/billing/accounts/{account}', [Back\BillingSettingsController::class, 'updateAccount'])->name('billing.accounts.update');
        Route::delete('settings/billing/accounts/{account}', [Back\BillingSettingsController::class, 'destroyAccount'])->name('billing.accounts.destroy');

        // Pengaturan
        Route::get('settings/integrations', [Back\IntegrationController::class, 'edit'])->name('integrations.edit');
        Route::put('settings/integrations/google', [Back\IntegrationController::class, 'saveGoogle'])->name('integrations.google.save');
        Route::get('settings/integrations/google/connect', [Back\IntegrationController::class, 'connect'])->name('integrations.google.connect');
        Route::get('settings/integrations/google/callback', [Back\IntegrationController::class, 'callback'])->name('integrations.google.callback');
        Route::delete('settings/integrations/google', [Back\IntegrationController::class, 'disconnect'])->name('integrations.google.disconnect');
        Route::post('settings/integrations/google/sync-all', [Back\IntegrationController::class, 'syncAll'])->name('integrations.google.sync-all');
    });

    // Hanya founder: kelola akun tim & peran
    Route::middleware('role:founder')->group(function () {
        Route::get('team', [Back\TeamController::class, 'index'])->name('team.index');
        Route::post('team', [Back\TeamController::class, 'store'])->name('team.store');
        Route::put('team/{user}', [Back\TeamController::class, 'update'])->name('team.update');

        // Audit log keamanan (hanya baca).
        Route::get('audit', [Back\AuditLogController::class, 'index'])->name('audit.index');
        Route::post('audit/verify', [Back\AuditLogController::class, 'verify'])->middleware('throttle:6,1')->name('audit.verify');

        // Tempat sampah: klien, project, lead yang dihapus (pulihkan / hapus permanen).
        Route::get('settings/trash', [Back\TrashController::class, 'index'])->name('trash.index');
        Route::post('settings/trash/{type}/{id}/restore', [Back\TrashController::class, 'restore'])->whereIn('type', ['client', 'project', 'lead'])->whereNumber('id')->name('trash.restore');
        Route::delete('settings/trash/{type}/{id}', [Back\TrashController::class, 'destroy'])->whereIn('type', ['client', 'project', 'lead'])->whereNumber('id')->name('trash.destroy');

        // Backup ke Google Drive (akun khusus backup).
        Route::get('settings/backup', [Back\BackupController::class, 'index'])->name('backups.index');
        Route::get('settings/backup/connect', [Back\BackupController::class, 'connect'])->name('backups.connect');
        Route::delete('settings/backup/connect', [Back\BackupController::class, 'disconnect'])->name('backups.disconnect');
        Route::post('settings/backup/run', [Back\BackupController::class, 'run'])->middleware('throttle:6,1')->name('backups.run');
        Route::post('settings/backup/verify', [Back\BackupController::class, 'verify'])->middleware('throttle:6,1')->name('backups.verify');
    });

    // Mode Developer: hanya anggota dengan "Akses developer" (diatur founder di halaman Tim).
    Route::prefix('developer')->name('developer.')->middleware('developer')->group(function () {
        Route::get('/', [Back\DeveloperController::class, 'index'])->name('index');
        Route::get('lookup', [Back\DeveloperController::class, 'lookup'])->name('lookup');
        Route::get('errors', [Back\DeveloperController::class, 'errors'])->name('errors.index');
        Route::get('errors/{group}', [Back\DeveloperController::class, 'showError'])->name('errors.show');
        Route::put('errors/{group}', [Back\DeveloperController::class, 'updateError'])->name('errors.update');
        Route::get('jobs', [Back\DeveloperController::class, 'jobs'])->name('jobs.index');
        Route::post('jobs/retry-all', [Back\DeveloperController::class, 'retryAllJobs'])->name('jobs.retry-all');
        Route::post('jobs/{uuid}/retry', [Back\DeveloperController::class, 'retryJob'])->name('jobs.retry');
        Route::delete('jobs/{uuid}', [Back\DeveloperController::class, 'destroyJob'])->name('jobs.destroy');
        Route::get('logs', [Back\DeveloperController::class, 'logs'])->name('logs');
        Route::get('emails', [Back\DeveloperController::class, 'emails'])->name('emails.index');
        Route::post('clients/{client}/view-as', [Back\ViewAsClientController::class, 'start'])->name('view-as.start');
        Route::post('emails/{mail}/resend', [Back\DeveloperController::class, 'resendEmail'])->middleware('throttle:30,1')->name('emails.resend');
    });

});

/*
|--------------------------------------------------------------------------
| Portal klien (/portal)
|--------------------------------------------------------------------------
*/
Route::prefix('portal')->name('portal.')->middleware(['portal.locale', 'inertia'])->group(function () {
    Route::middleware('guest:client')->group(function () {
        Route::get('login', [Portal\AuthController::class, 'create'])->name('login');
        Route::post('login', [Portal\AuthController::class, 'store'])->middleware('throttle:portal-login')->name('login.store');
        Route::get('forgot-password', [Portal\PasswordController::class, 'request'])->name('password.request');
        Route::post('forgot-password', [Portal\PasswordController::class, 'email'])->middleware('throttle:portal-login')->name('password.email');
        Route::get('reset-password/{token}', [Portal\PasswordController::class, 'reset'])->name('password.reset');
        Route::post('reset-password', [Portal\PasswordController::class, 'update'])->middleware('throttle:portal-login')->name('password.store');
        Route::get('activate/{client}', [Portal\PasswordController::class, 'activate'])->middleware('signed')->name('activate');
        Route::post('activate/{client}', [Portal\PasswordController::class, 'storeActivation'])->middleware('signed')->name('activate.store');
    });

    // Akhiri "Lihat sebagai klien" (tidak butuh login klien; hanya membersihkan sesi developer).
    Route::post('view-as/stop', [Back\ViewAsClientController::class, 'stop'])->middleware('auth:web')->name('view-as.stop');

    Route::middleware('auth:client')->group(function () {
        Route::post('logout', [Portal\AuthController::class, 'destroy'])->name('logout');
        Route::get('/', Portal\DashboardController::class)->name('dashboard');
        Route::get('projects/{project}', [Portal\ProjectController::class, 'show'])->name('projects.show');
        Route::post('projects/{project}/requests', [Portal\ProjectController::class, 'storeRequest'])->middleware('throttle:portal-actions')->name('requests.store');
        Route::post('requests/{projectRequest}/comments', [Portal\ProjectController::class, 'comment'])->middleware('throttle:portal-actions')->name('requests.comment');
        Route::post('milestones/{milestone}/approve', [Portal\ProjectController::class, 'approve'])->name('milestones.approve');
        Route::post('projects/{project}/review', [Portal\ProjectController::class, 'storeReview'])->middleware('throttle:portal-actions')->name('review.store');
        Route::post('projects/{project}/files', [Portal\ProjectController::class, 'upload'])->middleware('throttle:portal-actions')->name('files.store');
        Route::get('billing', [Portal\BillingController::class, 'index'])->name('billing');
        Route::get('invoices/{invoice}', [Portal\BillingController::class, 'show'])->name('invoices.show');
        Route::get('invoices/{invoice}/pdf', [Portal\BillingController::class, 'pdf'])->name('invoices.pdf');
        Route::post('invoices/{invoice}/pay', [Portal\BillingController::class, 'pay'])->middleware('throttle:portal-actions')->name('invoices.pay');
        Route::get('payments/{payment}/receipt', [Portal\BillingController::class, 'receipt'])->name('payments.receipt');
        Route::get('profile', [Portal\ProfileController::class, 'edit'])->name('profile');
        Route::put('profile', [Portal\ProfileController::class, 'update'])->name('profile.update');
        Route::put('profile/password', [Portal\ProfileController::class, 'password'])->name('profile.password');
    });
});

// Penawaran untuk penerima (lead/klien) tanpa login — link acak 48 karakter.
Route::prefix('portal/q')->middleware(['portal.locale', 'inertia'])->group(function () {
    Route::get('{token}', [Portal\QuoteViewController::class, 'show'])->name('quotes.public');
    Route::post('{token}', [Portal\QuoteViewController::class, 'respond'])->middleware('throttle:portal-actions')->name('quotes.public.respond');
    Route::get('{token}/pdf', [Portal\QuoteViewController::class, 'pdf'])->name('quotes.public.pdf');
});

// Nota pengeluaran (privat, signed URL — hanya dibuat di back-office).
Route::get('accounting/attachments/{expense}', [BookkeepingController::class, 'attachment'])->middleware('signed')->name('accounting.attachment');

// Bukti transfer (privat, signed URL).
Route::get('billing/proof/{payment}', PaymentProofController::class)->middleware('signed')->name('billing.proof');

// Unduh file project (signed URL hanya dibuat untuk pihak yang berhak melihat).
Route::get('files/{file}', FileController::class)->middleware('signed')->name('files.download');
