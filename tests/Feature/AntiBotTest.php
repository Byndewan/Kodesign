<?php

namespace Tests\Feature;

use App\Mail\NewChatMessageMail;
use App\Mail\NewContactMessage;
use App\Models\ChatConversation;
use App\Models\ContactMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Jebakan bot di live chat & form kontak tidak boleh menyaring pengunjung asli (mis. yang memakai
 * autofill browser), dan email notifikasi tidak boleh membuat keduanya macet.
 */
class AntiBotTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
    }

    private function chat(array $extra = [])
    {
        return $this->postJson('/chat/start', $extra + [
            'name' => 'Abyan', 'email' => 'abyan@contoh.co', 'body' => 'Halo, mau tanya.', 'visitor_id' => (string) Str::uuid(),
        ]);
    }

    public function test_honeypots_are_fully_hidden_so_browser_autofill_cannot_fill_them(): void
    {
        $html = $this->get('/id')->assertOk()->getContent();

        // display:none (atribut hidden) → autofill browser tidak mengisi; kolom di luar layar masih diisi.
        $this->assertMatchesRegularExpression('/<div hidden aria-hidden="true">\s*<input type="text" x-ref="honeypot"/', $html);
        $this->assertMatchesRegularExpression('/<div hidden aria-hidden="true">\s*<label for="company_website_/', $html);
        $this->assertStringNotContainsString('-left-[9999px]', $html);
    }

    public function test_chat_from_a_real_visitor_starts_even_when_quick_but_human(): void
    {
        $this->chat(['elapsed' => 2500])->assertCreated()->assertJsonStructure(['token', 'conversation']);
        $this->assertSame(1, ChatConversation::query()->count());
    }

    public function test_chat_bots_are_silently_rejected_and_logged(): void
    {
        $this->chat(['website' => 'http://spam'])->assertStatus(202);
        $this->chat(['elapsed' => 300])->assertStatus(202);

        $this->assertSame(0, ChatConversation::query()->count());
    }

    public function test_new_chat_email_is_queued_so_slow_mail_cannot_block_the_visitor(): void
    {
        $this->chat()->assertCreated();

        Mail::assertQueued(NewChatMessageMail::class);
        Mail::assertNotSent(NewChatMessageMail::class);
    }

    public function test_contact_form_time_trap_and_queued_notification(): void
    {
        $payload = ['name' => 'Budi', 'email' => 'budi@contoh.co', 'message' => 'Halo, saya mau bikin website toko.'];

        // Terkirim kurang dari 2 detik setelah form tampil → bot (pura-pura sukses, tidak disimpan).
        $this->from('/id')->post('/id/contact', $payload + ['elapsed' => 800])->assertSessionHas('contact_success');
        $this->assertSame(0, ContactMessage::query()->count());

        // Manusia (form tampil 30 detik lalu) → tersimpan & notifikasi lewat antrean.
        $this->from('/id')->post('/id/contact', $payload + ['elapsed' => 30000])->assertSessionHas('contact_success');
        $this->assertSame(1, ContactMessage::query()->count());
        Mail::assertNotSent(NewContactMessage::class);
    }
}
