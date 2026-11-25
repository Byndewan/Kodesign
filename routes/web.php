<?php

use App\Http\Controllers\Admin;
use App\Http\Controllers\BrowserErrorController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\LocaleRedirectController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\RealtimeAuthController;
use App\Http\Controllers\SitemapController;
use App\Support\Locales;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Login back-office (/admin/login)
|--------------------------------------------------------------------------
*/
Route::prefix('admin')->name('admin.')->middleware('admin.locale')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('login', [Admin\AuthController::class, 'create'])->name('login');
        Route::post('login', [Admin\AuthController::class, 'store'])->middleware('throttle:admin-login')->name('login.store');
    });

    Route::post('logout', [Admin\AuthController::class, 'destroy'])->middleware('auth:web')->name('logout');
});

/*
|--------------------------------------------------------------------------
| CMS website di back-office (/app/cms)
|--------------------------------------------------------------------------
| Nama route tetap "admin.*" agar semua tautan & kode lama tetap berlaku.
*/
Route::prefix('app/cms')->name('admin.')->middleware(['admin.locale', 'auth:web', 'active', 'admin.live', 'inertia'])->group(function () {
    Route::get('/', Admin\DashboardController::class)->name('dashboard');

    // Pages & Page Builder
    Route::resource('pages', Admin\PageController::class)->except('show');
    Route::get('pages/{page}/preview', [Admin\PageController::class, 'preview'])->name('pages.preview');
    Route::post('pages/{page}/sections', [Admin\SectionController::class, 'store'])->name('sections.store');
    Route::post('pages/{page}/sections/reorder', [Admin\SectionController::class, 'reorder'])->name('sections.reorder');

    Route::get('sections/{section}/edit', [Admin\SectionController::class, 'edit'])->name('sections.edit');
    Route::put('sections/{section}', [Admin\SectionController::class, 'update'])->name('sections.update');
    Route::delete('sections/{section}', [Admin\SectionController::class, 'destroy'])->name('sections.destroy');
    Route::post('sections/{section}/duplicate', [Admin\SectionController::class, 'duplicate'])->name('sections.duplicate');
    Route::patch('sections/{section}/toggle', [Admin\SectionController::class, 'toggle'])->name('sections.toggle');
    // POST/PUT: preview isi form yang belum disimpan (form edit memakai _method=PUT).
    Route::match(['get', 'post', 'put'], 'sections/{section}/preview', [Admin\SectionController::class, 'preview'])->name('sections.preview');

    // Konten
    Route::post('projects/reorder', [Admin\ProjectController::class, 'reorder'])->name('projects.reorder');
    Route::resource('projects', Admin\ProjectController::class)->except('show');

    Route::post('testimonials/reorder', [Admin\TestimonialController::class, 'reorder'])->name('testimonials.reorder');
    Route::resource('testimonials', Admin\TestimonialController::class)->except('show');

    Route::post('founders/reorder', [Admin\FounderController::class, 'reorder'])->name('founders.reorder');
    Route::resource('founders', Admin\FounderController::class)->except('show');

    // Pesan masuk
    Route::get('messages', [Admin\MessageController::class, 'index'])->name('messages.index');
    Route::get('messages/{message}', [Admin\MessageController::class, 'show'])->name('messages.show');
    Route::patch('messages/{message}/toggle', [Admin\MessageController::class, 'toggle'])->name('messages.toggle');
    Route::delete('messages/{message}', [Admin\MessageController::class, 'destroy'])->name('messages.destroy');

    // Pengaturan & akun
    Route::get('settings/{group?}', [Admin\SettingController::class, 'edit'])->name('settings.edit');
    Route::put('settings/{group}', [Admin\SettingController::class, 'update'])->name('settings.update');
    Route::get('profile', [Admin\ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('profile', [Admin\ProfileController::class, 'update'])->name('profile.update');

    // Live chat
    Route::get('chat', [Admin\ChatController::class, 'index'])->name('chat.index');
    Route::get('chat/conversations', [Admin\ChatController::class, 'conversations'])->name('chat.conversations');
    Route::get('chat/{conversation:public_id}/messages', [Admin\ChatController::class, 'messages'])->name('chat.messages');
    Route::post('chat/{conversation:public_id}/messages', [Admin\ChatController::class, 'send'])->middleware('throttle:chat-admin')->name('chat.send');
    Route::post('chat/{conversation:public_id}/read', [Admin\ChatController::class, 'read'])->name('chat.read');
    Route::patch('chat/{conversation:public_id}/status', [Admin\ChatController::class, 'status'])->name('chat.status');
    Route::delete('chat/{conversation:public_id}', [Admin\ChatController::class, 'destroy'])->name('chat.destroy');

    Route::post('uploads', [Admin\UploadController::class, 'store'])->middleware('throttle:uploads')->name('uploads.store');
});

// URL lama /admin/... → /app/cms/... (bookmark tetap berfungsi).
Route::get('admin', fn () => redirect('/app/cms', 301));
Route::get('admin/{path}', fn (string $path) => redirect('/app/cms/'.$path, 301))->where('path', '(?!login).*');

// Back-office bisnis (/app) & portal klien (/portal).
require __DIR__.'/business.php';

/*
|--------------------------------------------------------------------------
| Situs publik (/{locale}/...)
|--------------------------------------------------------------------------
*/
Route::get('/', LocaleRedirectController::class)->name('root');
Route::get('sitemap.xml', SitemapController::class)->name('sitemap');

/*
|--------------------------------------------------------------------------
| Live chat pengunjung & realtime (JSON API, akses via token chat — tanpa CSRF/sesi)
|--------------------------------------------------------------------------
*/
Route::prefix('chat')->name('chat.')->group(function () {
    Route::post('start', [ChatController::class, 'start'])->middleware('throttle:chat-start')->name('start');
    Route::get('attachments/{message}', [ChatController::class, 'attachment'])->middleware('signed')->name('attachment');
    Route::get('{publicId}/messages', [ChatController::class, 'messages'])->middleware('throttle:chat-read')->name('messages');
    Route::post('{publicId}/messages', [ChatController::class, 'send'])->middleware('throttle:chat-send')->name('send');
    Route::post('{publicId}/read', [ChatController::class, 'read'])->middleware('throttle:chat-read')->name('read');
});
Route::post('realtime/auth', RealtimeAuthController::class)->middleware('throttle:realtime-auth')->name('realtime.auth');

// Laporan error JavaScript dari browser (Mode Developer). Diam-diam, selalu 204.
Route::post('__browser-error', BrowserErrorController::class)->middleware('throttle:browser-errors')->name('browser-error');

Route::prefix('{locale}')->where(['locale' => Locales::pattern()])->middleware('locale')->group(function () {
    Route::get('/', [PageController::class, 'home'])->name('home');
    Route::get('projects', [ProjectController::class, 'index'])->name('projects.index');
    Route::get('projects/{slug}', [ProjectController::class, 'show'])->name('projects.show');
    Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:contact')->name('contact.store');
    Route::get('{slug}', [PageController::class, 'show'])->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')->name('page');
});
