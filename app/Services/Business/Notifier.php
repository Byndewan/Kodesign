<?php

namespace App\Services\Business;

use App\Mail\ClientNotification;
use App\Mail\TeamNotification;
use App\Models\Client;
use App\Models\ClientProject;
use App\Models\User;
use App\Services\Settings;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Pengirim email bisnis. Email ke klien SELALU dikirim (walau sedang online),
 * sesuai alur: klien wajib tahu setiap perkembangan penting project-nya.
 */
class Notifier
{
    public function __construct(protected Settings $settings) {}

    /**
     * @param  array<string, mixed>  $params
     */
    public function client(Client $client, string $type, array $params, string $url, ?string $body = null, ?array $pdf = null): void
    {
        $this->recipient($client->email, $client->name, $client->preferredLocale(), $type, $params, $url, $body, $pdf);
    }

    /**
     * Email ke penerima yang belum tentu punya akun klien (mis. penawaran untuk lead).
     *
     * @param  array<string, mixed>  $params
     * @param  array{kind: string, id: int}|null  $pdf
     */
    public function recipient(string $email, string $name, string $locale, string $type, array $params, string $url, ?string $body = null, ?array $pdf = null): void
    {
        $this->safely(function () use ($email, $name, $locale, $type, $params, $url, $body, $pdf) {
            Mail::to($email, $name)->send(new ClientNotification(
                $type,
                $params + ['name' => $name, 'site' => $this->settings->siteName()],
                $url,
                $body,
                $locale,
                $pdf,
            ));
        });
    }

    /** Email ke tim: PM project (bila ada) + email kontak di pengaturan. */
    public function team(?ClientProject $project, string $title, string $intro, string $url, ?string $body = null): void
    {
        $recipients = array_filter([
            $project?->manager?->email,
            $this->settings->get('contact.email'),
        ], fn ($email) => filter_var($email, FILTER_VALIDATE_EMAIL));

        foreach (array_unique($recipients) as $email) {
            $this->safely(fn () => Mail::to($email)->send(new TeamNotification($title, $intro, $url, $body)));
        }
    }

    /** Label status dalam bahasa klien. */
    public function label(Client $client, string $group, string $value): string
    {
        return trans("portal.{$group}.{$value}", [], $client->preferredLocale());
    }

    protected function safely(callable $send): void
    {
        try {
            $send();
        } catch (Throwable $e) {
            Log::warning('Gagal mengirim email: '.$e->getMessage());
        }
    }

    /** Semua founder aktif (untuk keperluan lain, mis. ringkasan). */
    public function founders()
    {
        return User::query()->where('is_active', true)->get();
    }
}
