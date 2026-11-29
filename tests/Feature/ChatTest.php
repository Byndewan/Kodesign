<?php

namespace Tests\Feature;

use App\Events\AdminDataChanged;
use App\Events\ChatConversationChanged;
use App\Events\ChatMessageSent;
use App\Events\ChatMessagesRead;
use App\Events\SiteContentUpdated;
use App\Mail\ChatReplyMail;
use App\Mail\NewChatMessageMail;
use App\Models\ChatConversation;
use App\Models\ChatMessage;
use App\Models\Project;
use App\Services\Settings;
use Illuminate\Contracts\Broadcasting\Factory as BroadcastFactory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ChatTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** Broadcaster palsu: menampung event yang dikirim. */
    protected object $broadcasts;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => '1',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 6001,
            'broadcasting.connections.reverb.options.scheme' => 'http',
        ]);

        // Channel didaftarkan saat boot ke driver default ("null" di test) — daftarkan ulang ke Reverb.
        require base_path('routes/channels.php');

        $this->broadcasts = new class
        {
            public array $events = [];

            public function queue(object $event): void
            {
                $this->events[] = $event;
            }

            public function connection($name = null)
            {
                return $this;
            }
        };
        $this->app->instance(BroadcastFactory::class, $this->broadcasts);

        // Tidak ada yang online (hindari panggilan HTTP ke Reverb).
        Cache::put('realtime.presence', [], 60);

        Storage::fake('local');
        Mail::fake();
    }

    protected function broadcasted(string $class): array
    {
        return array_values(array_filter($this->broadcasts->events, fn ($e) => $e instanceof $class));
    }

    protected function startChat(array $overrides = []): array
    {
        $response = $this->postJson('/chat/start', array_merge([
            'name' => 'Rina',
            'email' => 'Rina@Example.com',
            'body' => 'Halo, saya mau tanya harga website.',
            'locale' => 'en',
            'visitor_id' => (string) Str::uuid(),
            'page_url' => url('/en'),
        ], $overrides))->assertCreated();

        return $response->json();
    }

    // ---------------------------------------------------------------- pengunjung

    public function test_widget_is_rendered_and_can_be_disabled(): void
    {
        $this->get('/id')->assertOk()->assertSee('x-data="chatWidget(', false)->assertSee('Halo! 👋');
        $this->get('/en')->assertSee('Chat with us');

        app(Settings::class)->put('chat', ['enabled' => false]);

        $this->get('/id')->assertDontSee('chatWidget(', false);
        $this->postJson('/chat/start', [])->assertNotFound();
    }

    public function test_start_requires_name_email_and_message(): void
    {
        $this->postJson('/chat/start', ['locale' => 'id'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'email', 'visitor_id', 'body']);

        $this->postJson('/chat/start', ['name' => 'A', 'email' => 'bukan-email', 'body' => 'x', 'visitor_id' => 'abc'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'visitor_id']);

        $this->assertSame(0, ChatConversation::query()->count());
    }

    public function test_visitor_starts_chat_without_login(): void
    {
        $data = $this->startChat();

        $conversation = ChatConversation::query()->firstOrFail();
        $this->assertSame('rina@example.com', $conversation->email);
        $this->assertSame('en', $conversation->locale);
        $this->assertSame(url('/en'), $conversation->page_url);
        $this->assertSame($data['token'], $conversation->plainToken());
        $this->assertNotSame($data['token'], $conversation->token_hash);
        $this->assertCount(1, $data['messages']);
        $this->assertTrue($conversation->isUnreadForAdmin());

        $this->assertCount(1, $this->broadcasted(ChatMessageSent::class));
        $this->assertCount(1, $this->broadcasted(ChatConversationChanged::class));

        // Admin offline → email notifikasi ke admin.
        Mail::assertQueued(NewChatMessageMail::class, fn ($mail) => $mail->hasTo('hello@codevas.id'));
    }

    public function test_honeypot_blocks_bots(): void
    {
        $this->postJson('/chat/start', ['website' => 'spam', 'name' => 'Bot'])->assertStatus(202);
        $this->assertSame(0, ChatConversation::query()->count());
    }

    public function test_token_is_required_to_read_or_send(): void
    {
        $data = $this->startChat();
        $id = $data['conversation']['id'];

        $this->getJson("/chat/{$id}/messages")->assertNotFound();
        $this->getJson("/chat/{$id}/messages", ['X-Chat-Token' => str_repeat('x', 48)])->assertNotFound();
        $this->postJson("/chat/{$id}/messages", ['body' => 'hi'], ['X-Chat-Token' => 'salah-token-yang-cukup-panjang'])->assertNotFound();
        $this->getJson('/chat/not-a-uuid/messages', ['X-Chat-Token' => $data['token']])->assertNotFound();

        $this->getJson("/chat/{$id}/messages", ['X-Chat-Token' => $data['token']])
            ->assertOk()
            ->assertJsonPath('conversation.id', $id)
            ->assertJsonCount(1, 'messages')
            ->assertJsonPath('admin_online', false);
    }

    public function test_visitor_sends_text_and_attachment(): void
    {
        $data = $this->startChat();
        $id = $data['conversation']['id'];
        $headers = ['X-Chat-Token' => $data['token'], 'Accept' => 'application/json'];

        $this->post("/chat/{$id}/messages", ['body' => "  Baris 1\r\n\r\n\r\n\r\nBaris 2 \u{0007}👨‍💻  "], $headers)
            ->assertCreated()
            ->assertJsonPath('message.body', "Baris 1\n\nBaris 2 👨‍💻");

        $this->post("/chat/{$id}/messages", ['file' => UploadedFile::fake()->image('desain.png', 400, 300)], $headers)
            ->assertCreated()
            ->assertJsonPath('message.attachment.is_image', true)
            ->assertJsonPath('message.attachment.name', 'desain.png');

        $message = ChatMessage::query()->whereNotNull('attachment_path')->firstOrFail();
        Storage::disk('local')->assertExists($message->attachment_path);

        // File privat: hanya bisa lewat signed URL.
        $this->get($message->attachmentUrl())->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('chat.attachment', $message))->assertForbidden();

        // Tipe berbahaya ditolak, pesan kosong ditolak.
        $this->post("/chat/{$id}/messages", ['file' => UploadedFile::fake()->create('shell.php', 1, 'text/x-php')], $headers)->assertStatus(422);
        $this->post("/chat/{$id}/messages", ['file' => UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')], $headers)->assertStatus(422);
        $this->post("/chat/{$id}/messages", ['body' => '   '], $headers)->assertStatus(422);
        $this->post("/chat/{$id}/messages", ['body' => str_repeat('a', 2001)], $headers)->assertStatus(422);
    }

    public function test_read_receipts(): void
    {
        $data = $this->startChat();
        $conversation = ChatConversation::query()->firstOrFail();
        $this->actingAs($this->admin());

        $reply = $this->postJson("/app/cms/chat/{$conversation->public_id}/messages", ['body' => 'Halo Rina!'])->assertCreated()->json('message');

        // Admin membalas = sudah membaca pesan pengunjung.
        $this->assertFalse($conversation->fresh()->isUnreadForAdmin());

        $this->postJson("/chat/{$conversation->public_id}/read", ['last_id' => 999999], ['X-Chat-Token' => $data['token']])->assertOk();
        $this->assertSame($reply['id'], $conversation->fresh()->visitor_last_read_id); // dibatasi ke ID terakhir

        $read = $this->broadcasted(ChatMessagesRead::class);
        $this->assertSame('visitor', end($read)->reader);
    }

    public function test_visitor_message_reopens_closed_conversation(): void
    {
        $data = $this->startChat();
        $conversation = ChatConversation::query()->firstOrFail();
        $conversation->update(['status' => 'closed']);

        $this->postJson("/chat/{$conversation->public_id}/messages", ['body' => 'Masih ada pertanyaan'], ['X-Chat-Token' => $data['token']])
            ->assertCreated()
            ->assertJsonPath('status', 'open');

        $this->assertTrue($conversation->fresh()->isOpen());
    }

    // ---------------------------------------------------------------- notifikasi email

    public function test_admin_email_respects_presence_and_cooldown(): void
    {
        Cache::put('realtime.presence', ['admin-1'], 60);
        $this->startChat();
        Mail::assertNothingSent(); // admin online → tidak perlu email

        Cache::put('realtime.presence', [], 60);
        $data = $this->startChat(['email' => 'budi@example.com']);
        Mail::assertQueued(NewChatMessageMail::class, 1);

        // Pesan berikutnya dalam 10 menit tidak mengirim email lagi.
        $this->postJson("/chat/{$data['conversation']['id']}/messages", ['body' => 'Halo?'], ['X-Chat-Token' => $data['token']]);
        Mail::assertQueued(NewChatMessageMail::class, 1);
    }

    public function test_visitor_gets_email_reply_only_when_away(): void
    {
        $visitorId = (string) Str::uuid();
        $data = $this->startChat(['visitor_id' => $visitorId]);
        $id = $data['conversation']['id'];
        $this->actingAs($this->admin());

        Cache::put('realtime.presence', ['v-'.$visitorId], 60);
        $this->postJson("/app/cms/chat/{$id}/messages", ['body' => 'Balasan saat online'])->assertCreated();
        Mail::assertNotQueued(ChatReplyMail::class);

        Cache::put('realtime.presence', [], 60);
        $this->postJson("/app/cms/chat/{$id}/messages", ['body' => 'Balasan saat offline <b>tebal</b>'])->assertCreated();

        Mail::assertQueued(ChatReplyMail::class, function (ChatReplyMail $mail) use ($data) {
            $html = $mail->render();

            return $mail->hasTo('rina@example.com')
                && $mail->locale === 'en'
                && str_contains($html, 'Continue the chat')
                && str_contains($html, '?chat='.$data['conversation']['id'].'.'.$data['token'])
                && str_contains($html, '&lt;b&gt;tebal&lt;/b&gt;');
        });
    }

    // ---------------------------------------------------------------- admin

    public function test_admin_chat_screens_and_actions(): void
    {
        $data = $this->startChat();
        $id = $data['conversation']['id'];

        $this->getJson("/app/cms/chat/{$id}/messages")->assertUnauthorized();
        $this->get('/app/cms/chat')->assertRedirect('/admin/login');

        $this->actingAs($this->admin());

        $this->get('/app/cms/chat')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Cms/Chat')->where('conversations.0.name', 'Rina')->where('conversations.0.unread', true));
        $this->get("/app/cms/chat?c={$id}")->assertOk()->assertInertia(fn (Assert $page) => $page->where('selected', $id));
        $this->get('/app/cms')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Cms/Dashboard')->where('unreadChatCount', 1));

        $this->getJson('/app/cms/chat/conversations?filter=unread')->assertOk()->assertJsonCount(1, 'conversations');
        $this->getJson('/app/cms/chat/conversations?q=harga')->assertOk()->assertJsonCount(1, 'conversations');
        $this->getJson('/app/cms/chat/conversations?q=tidakada')->assertOk()->assertJsonCount(0, 'conversations');

        $this->getJson("/app/cms/chat/{$id}/messages")
            ->assertOk()
            ->assertJsonPath('conversation.email', 'rina@example.com')
            ->assertJsonPath('conversation.visitor_online', false)
            ->assertJsonCount(1, 'messages');

        $this->postJson("/app/cms/chat/{$id}/read", ['last_id' => ChatMessage::query()->max('id')])
            ->assertOk()->assertJsonPath('unread_chats', 0);

        $this->patchJson("/app/cms/chat/{$id}/status", ['status' => 'closed'])->assertOk()->assertJsonPath('conversation.status', 'closed');
        $this->patchJson("/app/cms/chat/{$id}/status", ['status' => 'hapus'])->assertStatus(422);

        $this->post("/app/cms/chat/{$id}/messages", ['file' => UploadedFile::fake()->image('a.png')], ['Accept' => 'application/json'])->assertCreated();
        $path = ChatMessage::query()->whereNotNull('attachment_path')->value('attachment_path');

        $this->deleteJson("/app/cms/chat/{$id}")->assertOk();
        $this->assertSame(0, ChatConversation::query()->count());
        $this->assertSame(0, ChatMessage::query()->count());
        Storage::disk('local')->assertMissing($path);

        $deleted = $this->broadcasted(ChatConversationChanged::class);
        $this->assertSame('deleted', end($deleted)->action);

        // Token lama tidak berlaku lagi.
        $this->getJson("/chat/{$id}/messages", ['X-Chat-Token' => $data['token']])->assertNotFound();
    }

    // ---------------------------------------------------------------- otorisasi WebSocket

    public function test_realtime_auth_for_visitors(): void
    {
        $data = $this->startChat();
        $id = $data['conversation']['id'];
        $visitor = (string) Str::uuid();

        $this->postJson('/realtime/auth', ['socket_id' => '123.456', 'channel_name' => 'presence-online', 'visitor_id' => $visitor])
            ->assertOk()
            ->assertJsonStructure(['auth', 'channel_data'])
            ->assertJsonPath('channel_data', json_encode(['user_id' => 'v-'.$visitor, 'user_info' => ['id' => 'v-'.$visitor, 'type' => 'visitor']]));

        $this->postJson('/realtime/auth', ['socket_id' => '123.456', 'channel_name' => "private-chat.{$id}"])->assertForbidden();
        $this->postJson('/realtime/auth', ['socket_id' => '123.456', 'channel_name' => "private-chat.{$id}"], ['X-Chat-Token' => $data['token']])
            ->assertOk()->assertJsonStructure(['auth']);

        $this->postJson('/realtime/auth', ['socket_id' => '123.456', 'channel_name' => 'private-admin'])->assertForbidden();
        $this->postJson('/realtime/auth', ['socket_id' => 'bad', 'channel_name' => 'presence-online', 'visitor_id' => $visitor])->assertStatus(422);
    }

    public function test_admin_channels_require_login(): void
    {
        $this->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'private-admin'])->assertForbidden();

        $admin = $this->admin();
        $this->actingAs($admin)
            ->post('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => 'presence-online'])
            ->assertOk()
            ->assertSee('admin-'.$admin->id);
    }

    // ---------------------------------------------------------------- konten realtime

    public function test_saving_content_broadcasts_site_update_once(): void
    {
        $this->actingAs($this->admin());
        $project = Project::query()->firstOrFail();

        $this->put("/app/cms/projects/{$project->id}", [
            'title' => ['id' => 'Judul baru'], 'slug' => $project->slug, 'status' => 'done', 'progress' => 100,
        ])->assertSessionHasNoErrors();

        $this->assertCount(1, $this->broadcasted(SiteContentUpdated::class));
        $this->assertCount(1, $this->broadcasted(AdminDataChanged::class));

        // Validasi gagal / hanya preview → tidak ada broadcast.
        $this->broadcasts->events = [];
        $this->put("/app/cms/projects/{$project->id}", ['title' => ['id' => '']]);
        $this->put('/app/cms/sections/1/preview', ['variant' => 'default']);
        $this->assertSame([], $this->broadcasted(SiteContentUpdated::class));
    }

    public function test_contact_form_notifies_admins_live(): void
    {
        $this->from('/id')->post('/id/contact', ['name' => 'Sari', 'email' => 'sari@example.com', 'message' => 'Halo, mau konsultasi.']);

        $events = $this->broadcasted(AdminDataChanged::class);
        $this->assertCount(1, $events);
        $this->assertSame(1, $events[0]->broadcastWith()['unread_messages']);
    }

    public function test_pages_expose_live_regions_and_realtime_config(): void
    {
        $html = $this->get('/id')->assertOk()->getContent();

        $this->assertStringContainsString('data-live="header"', $html);
        $this->assertStringContainsString('data-live="section-', $html);
        $this->assertStringContainsString('window.CodevasRealtime = JSON.parse', $html);
        $this->assertStringContainsString('test-key', $html);
        $this->assertStringNotContainsString('test-secret', $html);

        // Hash stabil antar request (tanpa perubahan konten). Section kontak berisi token CSRF
        // per sesi, jadi yang dibandingkan header, footer, dan section tanpa form.
        $hashes = function (string $html): array {
            preg_match_all('/data-live="(header|footer|section-\d+)" data-hash="([^"]+)"/', $html, $m);
            $all = array_combine($m[1], $m[2]);
            // Dua section pertama (hero & about; section kontak ada di paling bawah).
            $sections = array_slice(array_filter($all, fn ($key) => str_starts_with($key, 'section-'), ARRAY_FILTER_USE_KEY), 0, 2, true);

            return array_intersect_key($all, array_flip(['header', 'footer'])) + $sections;
        };
        $this->assertCount(4, $hashes($html));
        $this->assertSame($hashes($html), $hashes($this->get('/id')->getContent()));
    }

    public function test_realtime_disabled_falls_back_gracefully(): void
    {
        config(['broadcasting.default' => 'null']);

        $this->get('/id')->assertOk()->assertSee('window.CodevasRealtime = null', false);
        $this->startChat();
        $this->postJson('/realtime/auth', ['socket_id' => '1.1', 'channel_name' => 'presence-online'])->assertNotFound();
    }
}
