<?php

namespace Tests\Feature;

use App\Mail\ClientNotification;
use App\Mail\TeamNotification;
use App\Models\MailLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

class MailLogTest extends TestCase
{
    use RefreshDatabase;

    private User $dev;

    protected function setUp(): void
    {
        parent::setUp();
        config(['queue.default' => 'sync', 'mail.default' => 'array']);
        $this->dev = User::factory()->create(['role' => 'founder', 'is_developer' => true]);
    }

    private function breakMailer(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('SMTP 535 autentikasi gagal');
            }

            public function __toString(): string
            {
                return 'broken://';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        Mail::forgetMailers();
    }

    public function test_sent_emails_are_logged_with_recipient_and_subject(): void
    {
        Mail::to('klien@contoh.co')->send(new TeamNotification('Halo tim', 'Intro', url('/')));

        $log = MailLog::query()->sole();
        $this->assertSame('sent', $log->status);
        $this->assertSame('TeamNotification', $log->mailable);
        $this->assertSame('Halo tim', $log->subject);
        $this->assertSame('klien@contoh.co', $log->recipients);
        $this->assertSame(1, $log->attempts);
        $this->assertNotNull($log->sent_at);
    }

    public function test_failed_emails_are_logged_and_can_be_resent(): void
    {
        $this->breakMailer();
        try {
            Mail::to('klien@contoh.co')->send(new TeamNotification('Tagihan', 'Intro', url('/')));
        } catch (RuntimeException) {
            // Queue sync melempar ulang error pengiriman.
        }

        $failed = MailLog::query()->sole();
        $this->assertSame('failed', $failed->status);
        $this->assertStringContainsString('SMTP 535', $failed->error);

        $this->actingAs($this->dev, 'web')->get(route('app.developer.emails.index', ['status' => 'failed']))
            ->assertInertia(fn (Assert $page) => $page->component('App/Developer/Emails')
                ->has('mails.data', 1)->where('mails.data.0.can_resend', true)->where('counts.failed', 1));

        // Mailer diperbaiki → kirim ulang.
        config(['mail.default' => 'array']);
        Mail::forgetMailers();
        $this->post(route('app.developer.emails.resend', $failed))->assertSessionHas('status');

        $resent = MailLog::query()->latest('id')->first();
        $this->assertNotSame($failed->id, $resent->id);
        $this->assertSame('sent', $resent->status);
        $this->assertSame($failed->id, $resent->resent_from_id);
        $this->assertSame($this->dev->id, $resent->resent_by);
        $this->assertSame('klien@contoh.co', $resent->recipients);
    }

    public function test_emails_with_secret_links_are_not_stored_for_resend(): void
    {
        Mail::to('klien@contoh.co')->send(new ClientNotification('reset', ['name' => 'Sari', 'site' => 'codevas'], url('/portal/reset/rahasia-token')));

        $log = MailLog::query()->sole();
        $this->assertSame('reset', $log->type);
        $this->assertNull($log->payload);
        $this->assertFalse($log->canResend());

        $this->actingAs($this->dev, 'web')->post(route('app.developer.emails.resend', $log))->assertSessionHas('error');
        $this->assertSame(1, MailLog::query()->count());
    }

    public function test_only_developers_can_open_the_email_log(): void
    {
        $founder = User::factory()->create(['role' => 'founder', 'is_developer' => false]);
        $this->actingAs($founder, 'web')->get(route('app.developer.emails.index'))->assertForbidden();
    }
}
