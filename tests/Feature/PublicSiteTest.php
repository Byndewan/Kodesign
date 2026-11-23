<?php

namespace Tests\Feature;

use App\Enums\ProjectStatus;
use App\Models\ContactMessage;
use App\Models\Page;
use App\Models\Project;
use App\Models\Section;
use App\Sections\SectionRegistry;
use App\Sections\SectionSettings;
use App\Support\HtmlSanitizer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicSiteTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    public function test_root_redirects_to_preferred_locale(): void
    {
        $this->withHeader('Accept-Language', 'id-ID,id;q=0.9')->get('/')->assertRedirect('/id');
        $this->withHeader('Accept-Language', 'de-DE')->get('/')->assertRedirect('/id'); // tidak didukung → default
        $this->withHeader('Accept-Language', 'en-US,en;q=0.9')->get('/')->assertRedirect('/en');
        $this->withUnencryptedCookie('locale', 'en')->get('/')->assertRedirect('/en');
    }

    public function test_home_renders_all_seeded_sections_in_both_languages(): void
    {
        $this->get('/id')
            ->assertOk()
            ->assertSee('lang="id"', false)
            ->assertSee('Kami merancang dan membangun')
            ->assertSee('data-section="projects"', false)
            ->assertSee('data-section="founders"', false)
            ->assertSee('data-animate-scope', false)
            ->assertSee('hreflang="en"', false);

        $this->get('/en')
            ->assertOk()
            ->assertSee('lang="en"', false)
            ->assertSee('We design and build')
            ->assertSee('Selected projects')
            ->assertDontSee('Project pilihan');
    }

    public function test_every_section_type_and_variant_renders_in_every_locale(): void
    {
        $page = Page::query()->create(['title' => ['id' => 'Uji', 'en' => 'Test'], 'slug' => 'uji', 'status' => 'published']);

        foreach (app(SectionRegistry::class)->all() as $key => $type) {
            foreach (array_keys($type->variants()) as $i => $variant) {
                foreach (['default', 'muted', 'brand-soft', 'brand', 'dark', 'image'] as $bg) {
                    $page->sections()->create([
                        'type' => $key,
                        'variant' => $variant,
                        'content' => $type->initialContent(),
                        'settings' => SectionSettings::normalize(['background' => $bg, 'align' => $i % 2 ? 'center' : 'left']),
                        'sort_order' => 0,
                    ]);
                }
            }
        }

        foreach (['id', 'en'] as $locale) {
            $response = $this->get("/{$locale}/uji")->assertOk();

            foreach (app(SectionRegistry::class)->keys() as $key) {
                $response->assertSee('data-section="'.$key.'"', false);
            }
        }
    }

    public function test_sections_render_with_empty_content_and_no_data(): void
    {
        Project::query()->delete();
        $page = Page::query()->create(['title' => ['id' => 'Kosong'], 'slug' => 'kosong', 'status' => 'published']);

        foreach (app(SectionRegistry::class)->all() as $key => $type) {
            foreach (array_keys($type->variants()) as $variant) {
                $page->sections()->create(['type' => $key, 'variant' => $variant, 'content' => [], 'settings' => []]);
            }
        }

        // Konten kosong & tipe/variant tak dikenal tidak boleh membuat halaman error.
        $page->sections()->create(['type' => 'tidak-ada', 'variant' => 'x']);
        $page->sections()->create(['type' => 'hero', 'variant' => 'variant-hilang']);

        $this->get('/id/kosong')->assertOk();
        $this->get('/en/kosong')->assertOk();
    }

    public function test_hidden_sections_are_not_rendered(): void
    {
        $home = Page::query()->where('is_home', true)->firstOrFail();
        $home->sections()->where('type', 'founders')->update(['is_visible' => false]);

        $this->get('/id')->assertOk()->assertDontSee('data-section="founders"', false);
    }

    public function test_draft_pages_are_hidden_and_home_slug_redirects(): void
    {
        Page::query()->create(['title' => ['id' => 'Rahasia'], 'slug' => 'rahasia', 'status' => 'draft']);
        Page::query()->create(['title' => ['id' => 'Layanan'], 'slug' => 'layanan', 'status' => 'published']);

        $this->get('/id/rahasia')->assertNotFound();
        $this->get('/id/layanan')->assertOk()->assertSee('Layanan');
        $this->get('/id/home')->assertRedirect('/id');
    }

    public function test_site_without_home_shows_coming_soon(): void
    {
        Page::query()->update(['is_home' => false]);

        $this->get('/id')->assertOk()->assertSee('Segera hadir');
        $this->get('/en')->assertOk()->assertSee('Coming soon');
    }

    public function test_unknown_locale_and_page_return_localized_404(): void
    {
        $this->get('/fr')->assertNotFound();
        $this->get('/id/tidak-ada')->assertNotFound()->assertSee('Halaman tidak ditemukan');
        $this->get('/en/missing-page')->assertNotFound()->assertSee('Page not found');
    }

    public function test_projects_index_filters_by_status(): void
    {
        $this->get('/id/projects')->assertOk()->assertSee('NusaPay')->assertSee('Arunika');

        $this->get('/id/projects?status=ongoing')
            ->assertOk()
            ->assertSee('Arunika')
            ->assertDontSee('NusaPay — Aplikasi');

        // Status tidak valid diabaikan.
        $this->get('/id/projects?status=hack')->assertOk()->assertSee('NusaPay');
    }

    public function test_project_detail_and_unpublished_project(): void
    {
        $this->get('/en/projects/nusa-pay')
            ->assertOk()
            ->assertSee('NusaPay — SME Payment App')
            ->assertSee('Client feedback') // testimoni terkait
            ->assertSee('href="'.url('/id/projects/nusa-pay').'"', false);

        Project::query()->where('slug', 'nusa-pay')->update(['is_published' => false]);

        $this->get('/en/projects/nusa-pay')->assertNotFound();
        $this->get('/id/projects')->assertDontSee('NusaPay — Aplikasi');
    }

    public function test_translation_falls_back_to_default_language(): void
    {
        Project::query()->create([
            'title' => ['id' => 'Hanya Indonesia'],
            'slug' => 'hanya-indonesia',
            'status' => ProjectStatus::Done,
        ]);

        $this->get('/en/projects/hanya-indonesia')->assertOk()->assertSee('Hanya Indonesia');
    }

    public function test_language_switcher_keeps_current_page(): void
    {
        $this->get('/id/projects?status=done')
            ->assertOk()
            ->assertSee('href="'.url('/en/projects').'?status=done"', false);
    }

    public function test_sitemap_is_valid_xml(): void
    {
        $response = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');

        $xml = simplexml_load_string($response->getContent());
        $this->assertNotFalse($xml);
        $this->assertStringContainsString('/en/projects/nusa-pay', $response->getContent());
    }

    public function test_contact_form_validation_errors_return_to_form(): void
    {
        $this->from('/id')->post('/id/contact', ['name' => '', 'email' => 'bukan-email', 'message' => 'pendek'])
            ->assertRedirect('/id#contact')
            ->assertSessionHasErrors(['name', 'email', 'message'], null, 'contact');

        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_contact_form_stores_message(): void
    {
        $this->from('/en')->post('/en/contact', [
            'name' => 'Budi',
            'email' => 'budi@example.com',
            'phone' => '+62 812-3456',
            'subject' => 'Website baru',
            'message' => 'Halo, saya ingin membuat website company profile.',
        ])->assertRedirect('/en#contact')->assertSessionHas('contact_success');

        $message = ContactMessage::query()->firstOrFail();
        $this->assertSame('en', $message->locale);
        $this->assertNull($message->read_at);

        $this->get('/en')->assertSee('Message sent!');
    }

    public function test_contact_honeypot_silently_drops_bots(): void
    {
        $payload = ['name' => 'Bot', 'email' => 'bot@example.com', 'message' => 'Spam spam spam spam', 'company_website' => 'http://spam'];

        $this->from('/id')->post('/id/contact', $payload)->assertSessionHas('contact_success');
        $this->assertSame(0, ContactMessage::query()->count());
    }

    public function test_contact_is_rate_limited(): void
    {
        $payload = ['name' => 'Budi', 'email' => 'budi@example.com', 'message' => 'Pesan yang cukup panjang'];

        for ($i = 0; $i < 3; $i++) {
            $this->from('/id')->post('/id/contact', $payload)->assertRedirect();
        }

        $this->from('/id')->post('/id/contact', $payload)->assertStatus(429);
        $this->assertSame(3, ContactMessage::query()->count());
    }

    public function test_contact_redirect_ignores_external_referer(): void
    {
        $this->withHeader('referer', 'https://evil.example/phish')
            ->post('/id/contact', ['name' => 'A', 'email' => 'a@b.co', 'message' => 'Pesan yang cukup panjang'])
            ->assertRedirect(url('/id').'#contact');
    }

    public function test_user_content_is_escaped_and_rich_text_sanitized(): void
    {
        $page = Page::query()->create(['title' => ['id' => 'XSS'], 'slug' => 'xss', 'status' => 'published']);
        $page->sections()->create([
            'type' => 'text',
            'content' => [
                'title' => ['id' => '<script>alert(1)</script>Judul'],
                'body' => ['id' => HtmlSanitizer::clean('<p onclick="x()">Aman<script>alert(2)</script><a href="javascript:alert(3)">link</a></p>')],
            ],
        ]);

        $html = $this->get('/id/xss')->assertOk()->getContent();

        $this->assertStringNotContainsString('<script>alert', $html);
        $this->assertStringNotContainsString('javascript:alert', $html);
        $this->assertStringNotContainsString('onclick="x()"', $html);
        $this->assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;Judul', $html);
    }

    public function test_logo_file_replaces_wordmark_when_present(): void
    {
        $path = public_path('images/logo_kodesign.png');
        $existed = is_file($path);

        if (! $existed) {
            $this->get('/id')->assertDontSee('logo_kodesign.png')->assertSee('tracking-[-0.04em]', false); // wordmark

            file_put_contents($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII='));
        }

        try {
            $this->get('/id')->assertSee('images/logo_kodesign.png?v=', false);
        } finally {
            if (! $existed) {
                unlink($path);
            }
        }
    }

    public function test_hero_highlight_is_escaped(): void
    {
        $home = Page::query()->where('is_home', true)->firstOrFail();
        /** @var Section $hero */
        $hero = $home->sections()->where('type', 'hero')->firstOrFail();
        $hero->update(['content' => array_merge($hero->content, [
            'title' => ['id' => 'Halo <b>dunia</b> digital'],
            'highlight' => ['id' => 'dunia</b>'],
        ])]);

        $this->get('/id')->assertOk()
            ->assertSee('Halo &lt;b&gt;<span class="text-accent">dunia&lt;/b&gt;</span> digital', false);
    }
}
