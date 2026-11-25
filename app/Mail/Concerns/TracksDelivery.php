<?php

namespace App\Mail\Concerns;

use App\Models\MailLog;
use Illuminate\Contracts\Queue\Factory as Queue;
use Illuminate\Support\Str;
use Throwable;

/**
 * Catat setiap email ke tabel mail_logs (Mode Developer → Email): antre → terkirim / gagal.
 *
 * Baris dibuat saat email masuk antrean (atau saat dikirim langsung). ID-nya ikut terserialisasi
 * ke job queue sehingga setiap percobaan ulang memperbarui baris yang sama. Pencatatan tidak
 * pernah menggagalkan pengiriman email.
 */
trait TracksDelivery
{
    public ?int $mailLogId = null;

    public function queue(Queue $queue)
    {
        $this->startMailLog('queued');

        return parent::queue($queue);
    }

    public function later($delay, Queue $queue)
    {
        $this->startMailLog('queued');

        return parent::later($delay, $queue);
    }

    public function send($mailer)
    {
        $this->startMailLog('queued');

        try {
            $sent = parent::send($mailer);
        } catch (Throwable $e) {
            $this->updateMailLog(fn (MailLog $log) => $log->forceFill([
                'status' => 'failed',
                'attempts' => $log->attempts + 1,
                'error' => Str::limit(get_class($e).': '.$e->getMessage(), 2000, '…'),
                'failed_at' => now(),
            ])->save());

            throw $e;
        }

        $this->updateMailLog(fn (MailLog $log) => $log->forceFill([
            'status' => 'sent',
            'attempts' => $log->attempts + 1,
            'error' => null,
            'sent_at' => now(),
        ])->save());

        return $sent;
    }

    /** Email yang memuat link rahasia (reset password, aktivasi) tidak disimpan untuk dikirim ulang. */
    public function resendable(): bool
    {
        return true;
    }

    /** Jenis email (untuk filter), mis. "invoice" pada email klien. */
    public function mailLogType(): ?string
    {
        return null;
    }

    private function startMailLog(string $status): void
    {
        if ($this->mailLogId) {
            return;
        }

        rescue(function () use ($status) {
            $subject = rescue(fn () => $this->withLocale($this->locale ?? app()->getLocale(), fn () => method_exists($this, 'envelope') ? $this->envelope()->subject : $this->subject), null, false);
            $recipients = collect([...$this->to, ...$this->cc, ...$this->bcc])->pluck('address')->filter()->unique()->implode(', ');

            $log = MailLog::query()->create([
                'mailable' => class_basename(static::class),
                'type' => $this->mailLogType(),
                'subject' => Str::limit((string) ($subject ?? $this->subject), 290, '…'),
                'recipients' => Str::limit($recipients ?: '—', 990, '…'),
                'status' => $status,
                'payload' => $this->resendable() ? serialize($this) : null,
            ]);

            $this->mailLogId = $log->id;
        }, report: false);
    }

    private function updateMailLog(callable $update): void
    {
        if (! $this->mailLogId) {
            return;
        }

        rescue(function () use ($update) {
            if ($log = MailLog::query()->find($this->mailLogId)) {
                $update($log);
            }
        }, report: false);
    }
}
