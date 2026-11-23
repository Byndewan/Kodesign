<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Founder;
use App\Models\Page;
use App\Models\Project;
use App\Models\Section;
use App\Models\Testimonial;
use App\Models\User;
use App\Rules\UploadPath;
use App\Sections\SectionRegistry;
use App\Services\Settings;
use App\Services\SettingsSchema;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    // ---------------------------------------------------------------- auth

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get('/app/cms')->assertRedirect('/admin/login');
        $this->get('/app/cms/projects')->assertRedirect('/admin/login');
        $this->post('/app/cms/uploads')->assertRedirect('/admin/login');
    }

    public function test_admin_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['email' => 'boss@test.local', 'password' => 'rahasia123']);

        $this->post('/admin/login', ['email' => 'boss@test.local', 'password' => 'salah'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', ['email' => 'boss@test.local', 'password' => 'rahasia123'])
            ->assertRedirect('/app');
        $this->assertAuthenticatedAs($user);

        $this->get('/admin/login')->assertRedirect('/app');

        // URL lama /admin/... diarahkan ke /app/cms/...
        $this->get('/admin')->assertRedirect('/app/cms');
        $this->get('/admin/pages')->assertRedirect('/app/cms/pages');

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_login_is_throttled(): void
    {
        User::factory()->create(['email' => 'boss@test.local', 'password' => 'rahasia123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/admin/login', ['email' => 'boss@test.local', 'password' => 'salah']);
        }

        $this->post('/admin/login', ['email' => 'boss@test.local', 'password' => 'rahasia123'])
            ->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    // ---------------------------------------------------------------- render semua halaman admin

    public function test_all_admin_screens_render(): void
    {
        $this->actingAs($this->admin());

        $page = Page::query()->where('is_home', true)->firstOrFail();
        $project = Project::query()->firstOrFail();
        $testimonial = Testimonial::query()->firstOrFail();
        $founder = Founder::query()->firstOrFail();
        $message = ContactMessage::query()->create(['name' => 'A', 'email' => 'a@b.co', 'message' => 'Halo halo halo']);

        $urls = [
            '/app/cms', '/app/cms/pages', '/app/cms/pages/create', "/app/cms/pages/{$page->id}/edit",
            "/app/cms/pages/{$page->id}/preview", "/app/cms/pages/{$page->id}/preview?locale=en",
            '/app/cms/projects', '/app/cms/projects?status=ongoing&q=nusa', '/app/cms/projects/create', "/app/cms/projects/{$project->id}/edit",
            '/app/cms/testimonials', '/app/cms/testimonials/create', "/app/cms/testimonials/{$testimonial->id}/edit",
            '/app/cms/founders', '/app/cms/founders/create', "/app/cms/founders/{$founder->id}/edit",
            '/app/cms/messages', '/app/cms/messages?filter=unread&q=halo', "/app/cms/messages/{$message->id}",
            '/app/cms/profile',
        ];

        foreach (array_keys(SettingsSchema::groups()) as $group) {
            $urls[] = "/app/cms/settings/{$group}";
        }

        foreach ($page->sections as $section) {
            $urls[] = "/app/cms/sections/{$section->id}/edit";
            $urls[] = "/app/cms/sections/{$section->id}/preview?locale=en";
        }

        foreach ($urls as $url) {
            $this->get($url)->assertOk();
        }

        $this->get('/app/cms/settings/tidak-ada')->assertNotFound();

        // Layar CMS memakai halaman Vue di back-office (/app) dengan skema field dari server.
        $components = [
            '/app/cms' => 'Cms/Dashboard',
            '/app/cms/pages' => 'Cms/Pages/Index',
            '/app/cms/pages/create' => 'Cms/Pages/Create',
            "/app/cms/pages/{$page->id}/edit" => 'Cms/Pages/Edit',
            '/app/cms/projects' => 'Cms/Projects/Index',
            "/app/cms/projects/{$project->id}/edit" => 'Cms/Resource/Form',
            '/app/cms/testimonials' => 'Cms/Testimonials/Index',
            '/app/cms/founders/create' => 'Cms/Resource/Form',
            '/app/cms/messages' => 'Cms/Messages/Index',
            "/app/cms/messages/{$message->id}" => 'Cms/Messages/Show',
            '/app/cms/settings/general' => 'Cms/Settings',
            '/app/cms/profile' => 'Cms/Profile',
            '/app/cms/chat' => 'Cms/Chat',
        ];
        foreach ($components as $url => $component) {
            $this->get($url)->assertInertia(fn (Assert $p) => $p->component($component));
        }

        $section = $page->sections->first();
        $this->get("/app/cms/sections/{$section->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->component('Cms/Sections/Edit')
            ->has('fields.0.type')
            ->has('settingFields')
            ->where('cms.defaultLocale', 'id')
            ->has('cms.locales', 2));
        $this->get("/app/cms/projects/{$project->id}/edit")->assertInertia(fn (Assert $p) => $p
            ->where('values.title.id', $project->getTranslations('title')['id'])
            ->has('main.0.translatable'));
    }

    // ---------------------------------------------------------------- projects

    public function test_project_crud_with_translations_and_auto_slug(): void
    {
        $this->actingAs($this->admin());

        $payload = [
            'title' => ['id' => 'Aplikasi Kasir Baru', 'en' => 'New POS App'],
            'slug' => '',
            'summary' => ['id' => 'Ringkasan', 'en' => ''],
            'description' => ['id' => '<p>Isi <script>x</script></p>', 'en' => ''],
            'status' => 'ongoing',
            'progress' => '150',
            'tech_stack' => 'Laravel, Vue, laravel , ',
            'year' => '2026',
            'started_at' => '2026-01-10',
            'finished_at' => '',
            'live_url' => 'https://contoh.id',
            'is_published' => '1',
            'is_featured' => '0',
        ];

        $this->post('/app/cms/projects', $payload)->assertSessionHasErrors('progress');

        $payload['progress'] = '55';
        $this->post('/app/cms/projects', $payload)->assertRedirect()->assertSessionHasNoErrors();

        $project = Project::query()->where('slug', 'aplikasi-kasir-baru')->firstOrFail();
        $this->assertSame('New POS App', $project->translate('title', 'en'));
        $this->assertSame(['id' => 'Ringkasan'], $project->getTranslations('summary'));
        $this->assertSame(['Laravel', 'Vue'], $project->tech_stack);
        $this->assertStringNotContainsString('<script>', $project->translate('description', 'id'));
        $this->assertSame(55, $project->progress);

        // Slug otomatis unik
        $this->post('/app/cms/projects', $payload)->assertSessionHasNoErrors();
        $this->assertTrue(Project::query()->where('slug', 'aplikasi-kasir-baru-2')->exists());

        // Slug manual yang bentrok ditolak
        $this->put("/app/cms/projects/{$project->id}", ['slug' => 'aplikasi-kasir-baru-2'] + $payload)->assertSessionHasErrors('slug');

        // Validasi tanggal & URL
        $this->put("/app/cms/projects/{$project->id}", ['finished_at' => '2025-01-01', 'live_url' => 'javascript:alert(1)'] + $payload)
            ->assertSessionHasErrors(['finished_at', 'live_url']);

        $this->put("/app/cms/projects/{$project->id}", ['status' => 'done', 'finished_at' => '2026-05-01'] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('done', $project->fresh()->status->value);
        $this->assertSame(100, $project->fresh()->displayProgress());

        $this->delete("/app/cms/projects/{$project->id}")->assertRedirect('/app/cms/projects');
        $this->assertNull($project->fresh());
    }

    public function test_title_is_required_in_default_language(): void
    {
        $this->actingAs($this->admin());

        $this->post('/app/cms/projects', ['title' => ['id' => '', 'en' => 'Only English'], 'status' => 'done'])
            ->assertSessionHasErrors('title.id');
    }

    public function test_reorder_projects_and_reject_unknown_ids(): void
    {
        $this->actingAs($this->admin());
        $ids = Project::query()->pluck('id')->reverse()->values()->all();

        $this->postJson('/app/cms/projects/reorder', ['ids' => $ids])->assertOk();
        $this->assertSame($ids, Project::query()->ordered()->pluck('id')->all());

        $this->postJson('/app/cms/projects/reorder', ['ids' => [999999]])->assertStatus(422);
        $this->postJson('/app/cms/projects/reorder', ['ids' => 'x'])->assertStatus(422);
    }

    // ---------------------------------------------------------------- testimonials & founders

    public function test_testimonial_and_founder_crud(): void
    {
        $this->actingAs($this->admin());
        $project = Project::query()->firstOrFail();

        $this->post('/app/cms/testimonials', [
            'name' => 'Sari', 'company' => 'PT Maju',
            'role' => ['id' => 'CEO', 'en' => 'CEO'],
            'quote' => ['id' => 'Mantap sekali hasilnya.', 'en' => 'Great results.'],
            'rating' => '', 'project_id' => (string) $project->id, 'is_visible' => '1',
        ])->assertSessionHasNoErrors();

        $t = Testimonial::query()->where('name', 'Sari')->firstOrFail();
        $this->assertNull($t->rating);
        $this->assertSame($project->id, $t->project_id);

        $this->post('/app/cms/testimonials', ['name' => 'X', 'quote' => ['id' => 'ok'], 'rating' => '9', 'project_id' => '99999'])
            ->assertSessionHasErrors(['rating', 'project_id']);

        $this->post('/app/cms/founders', [
            'name' => 'Budi Founder',
            'role' => ['id' => 'CEO'],
            'socials' => ['linkedin' => 'https://linkedin.com/in/budi', 'github' => '', 'email' => 'budi@kodesign.id'],
            'is_visible' => '1',
        ])->assertSessionHasNoErrors();

        $founder = Founder::query()->where('name', 'Budi Founder')->firstOrFail();
        $this->assertSame(['linkedin' => 'https://linkedin.com/in/budi', 'email' => 'budi@kodesign.id'], $founder->socials);
        $this->assertSame('mailto:budi@kodesign.id', $founder->socialLinks()['email']);

        $this->get('/id')->assertSee('Budi Founder');
    }

    // ---------------------------------------------------------------- pages

    public function test_page_rules_for_slug_and_home(): void
    {
        $this->actingAs($this->admin());
        $home = Page::query()->where('is_home', true)->firstOrFail();

        $this->post('/app/cms/pages', ['title' => ['id' => 'Projects'], 'slug' => 'projects', 'status' => 'published'])
            ->assertSessionHasErrors('slug');

        $this->post('/app/cms/pages', ['title' => ['id' => 'Tentang Kami'], 'slug' => '', 'status' => 'published', 'is_home' => '0'])
            ->assertSessionHasNoErrors();
        $about = Page::query()->where('slug', 'tentang-kami')->firstOrFail();

        // Home tidak bisa dinonaktifkan/dihapus langsung
        $this->put("/app/cms/pages/{$home->id}", ['title' => ['id' => 'Beranda'], 'slug' => 'home', 'status' => 'published', 'is_home' => '0'])
            ->assertSessionHasErrors('is_home');
        $this->delete("/app/cms/pages/{$home->id}")->assertSessionHas('error');

        // Jadikan halaman lain Home → hanya satu Home
        $this->put("/app/cms/pages/{$about->id}", ['title' => ['id' => 'Tentang Kami'], 'slug' => 'tentang-kami', 'status' => 'published', 'is_home' => '1'])
            ->assertSessionHasNoErrors();
        $this->assertSame(1, Page::query()->where('is_home', true)->count());
        $this->assertTrue($about->fresh()->is_home);

        $this->delete("/app/cms/pages/{$home->id}")->assertRedirect('/app/cms/pages');
        $this->assertSame(0, Section::query()->where('page_id', $home->id)->count());
    }

    // ---------------------------------------------------------------- page builder

    public function test_add_every_section_type_and_open_editor(): void
    {
        $this->actingAs($this->admin());
        $page = Page::query()->create(['title' => ['id' => 'Builder'], 'slug' => 'builder', 'status' => 'published']);

        foreach (app(SectionRegistry::class)->keys() as $type) {
            $this->post("/app/cms/pages/{$page->id}/sections", ['type' => $type])->assertRedirect();
        }

        $this->post("/app/cms/pages/{$page->id}/sections", ['type' => 'evil'])->assertSessionHasErrors('type');

        foreach ($page->sections()->get() as $section) {
            $this->get("/app/cms/sections/{$section->id}/edit")->assertOk();
        }

        $this->get('/id/builder')->assertOk();
    }

    public function test_update_section_content_repeater_and_style(): void
    {
        $this->actingAs($this->admin());
        $home = Page::query()->where('is_home', true)->firstOrFail();
        $about = $home->sections()->where('type', 'about')->firstOrFail();

        $payload = [
            'variant' => 'centered',
            'label' => 'Tentang',
            'is_visible' => '1',
            'content' => [
                'eyebrow' => ['id' => 'Siapa kami', 'en' => 'Who we are'],
                'title' => ['id' => 'Judul baru', 'en' => 'New title'],
                'body' => ['id' => '<p>Halo</p>', 'en' => '<p></p>'],
                'stats' => [
                    'nk2' => ['value' => '10+', 'label' => ['id' => 'Tahun', 'en' => 'Years']],
                    'nk1' => ['value' => '200', 'label' => ['id' => 'Klien', 'en' => '']],
                ],
                'values' => [],
                'cta' => ['label' => ['id' => 'Kontak'], 'url' => '#contact'],
            ],
            'settings' => [
                'background' => 'brand', 'container' => 'wide', 'spacing_top' => 'sm', 'spacing_bottom' => 'xl',
                'align' => 'center', 'visibility' => 'all', 'animate' => '0', 'anchor' => 'tentang',
            ],
        ];

        $this->put("/app/cms/sections/{$about->id}", $payload)->assertRedirect("/app/cms/sections/{$about->id}/edit")->assertSessionHasNoErrors();

        $about->refresh();
        $this->assertSame('centered', $about->variant);
        $this->assertSame(['10+', '200'], array_column($about->content['stats'], 'value')); // urutan sesuai form
        $this->assertSame([], $about->content['values']);
        $this->assertSame(['id' => '<p>Halo</p>'], $about->content['body']); // editor kosong dibuang
        $this->assertFalse($about->settings['animate']);
        $this->assertSame('tentang', $about->settings['anchor']);

        $this->get('/en')->assertOk()->assertSee('New title')->assertSee('id="tentang"', false)->assertSee('tone-brand', false);
        $this->get('/en')->assertSee('Klien'); // label EN kosong → fallback ID

        // Nilai tidak valid ditolak
        $bad = $payload;
        $bad['variant'] = 'hack';
        $bad['settings']['background'] = 'red';
        $bad['settings']['anchor'] = 'Bad Anchor!';
        $bad['content']['cta']['url'] = 'javascript:alert(1)';
        $bad['content']['stats'] = array_fill(0, 5, ['value' => '1']);
        $this->put("/app/cms/sections/{$about->id}", $bad)->assertSessionHasErrors([
            'variant', 'settings.background', 'settings.anchor', 'content.cta.url', 'content.stats',
        ]);

        $this->put("/app/cms/sections/{$about->id}", ['content' => ['image' => '../../.env']] + $payload)
            ->assertSessionHasErrors('content.image');

        // Simpan & kembali ke halaman
        $this->put("/app/cms/sections/{$about->id}", $payload + ['redirect' => 'page'])->assertRedirect("/app/cms/pages/{$home->id}/edit");
    }

    public function test_duplicate_anchor_is_made_unique(): void
    {
        $this->actingAs($this->admin());
        $home = Page::query()->where('is_home', true)->firstOrFail();

        $this->post("/app/cms/pages/{$home->id}/sections", ['type' => 'contact']);
        $new = Section::query()->where('page_id', $home->id)->where('type', 'contact')->orderByDesc('id')->firstOrFail();

        $this->assertSame('contact-2', $new->settings['anchor']);
    }

    public function test_section_duplicate_toggle_reorder_delete(): void
    {
        $this->actingAs($this->admin());
        $home = Page::query()->where('is_home', true)->firstOrFail();
        $hero = $home->sections()->where('type', 'hero')->firstOrFail();
        $count = $home->sections()->count();

        $this->post("/app/cms/sections/{$hero->id}/duplicate")->assertRedirect();
        $this->assertSame($count + 1, $home->sections()->count());
        $copy = $home->sections()->get()->get(1);
        $this->assertSame('hero', $copy->type);
        $this->assertNull($copy->settings['anchor']);

        $this->patch("/app/cms/sections/{$hero->id}/toggle")->assertRedirect();
        $this->assertFalse($hero->fresh()->is_visible);
        $this->patchJson("/app/cms/sections/{$hero->id}/toggle")->assertOk()->assertJson(['visible' => true]);

        $ids = $home->sections()->pluck('id')->reverse()->values()->all();
        $this->postJson("/app/cms/pages/{$home->id}/sections/reorder", ['ids' => $ids])->assertOk();
        $this->assertSame($ids, $home->sections()->pluck('id')->all());

        // Section milik halaman lain tidak boleh ikut diurutkan
        $other = Page::query()->create(['title' => ['id' => 'Lain'], 'slug' => 'lain', 'status' => 'draft']);
        $otherSection = $other->sections()->create(['type' => 'text']);
        $this->postJson("/app/cms/pages/{$home->id}/sections/reorder", ['ids' => [$otherSection->id]])->assertStatus(422);

        $this->delete("/app/cms/sections/{$copy->id}")->assertRedirect("/app/cms/pages/{$home->id}/edit");
        $this->assertNull($copy->fresh());
    }

    public function test_section_preview_renders_unsaved_changes_without_saving(): void
    {
        $this->actingAs($this->admin());
        $hero = Section::query()->where('type', 'hero')->firstOrFail();

        $this->put("/app/cms/sections/{$hero->id}/preview", [
            'variant' => 'split',
            'preview_locale' => 'en',
            'content' => ['title' => ['id' => 'Judul preview', 'en' => 'Preview title']],
            'settings' => ['background' => 'dark'],
        ])->assertOk()->assertSee('Preview title')->assertSee('tone-dark', false)->assertSee('noindex', false);

        $this->assertNotSame('split', $hero->fresh()->variant);
        $this->assertStringNotContainsString('Preview', $hero->fresh()->content['title']['en']);
    }

    // ---------------------------------------------------------------- uploads

    public function test_image_upload_and_use_in_section(): void
    {
        Storage::fake('uploads');
        $this->actingAs($this->admin());

        $response = $this->post('/app/cms/uploads', ['file' => UploadedFile::fake()->image('foto.png', 800, 600)], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonStructure(['path', 'url', 'width', 'height']);

        $path = $response->json('path');
        Storage::disk('uploads')->assertExists($path);
        $this->assertMatchesRegularExpression(UploadPath::PATTERN, $path);

        $this->post('/app/cms/uploads', ['file' => UploadedFile::fake()->create('virus.php', 10, 'text/x-php')], ['Accept' => 'application/json'])
            ->assertStatus(422);
        $this->post('/app/cms/uploads', ['file' => UploadedFile::fake()->create('logo.svg', 5, 'image/svg+xml')], ['Accept' => 'application/json'])
            ->assertStatus(422);

        $founder = Founder::query()->firstOrFail();
        $this->put("/app/cms/founders/{$founder->id}", ['name' => $founder->name, 'photo' => $path, 'is_visible' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($path, $founder->fresh()->photo);
        $this->get('/id')->assertSee('/uploads/'.$path, false);
    }

    // ---------------------------------------------------------------- settings

    public function test_settings_update_and_validation(): void
    {
        $this->actingAs($this->admin());

        $this->put('/app/cms/settings/theme', ['values' => ['brand_color' => 'merah', 'font' => 'comic-sans']])
            ->assertSessionHasErrors(['values.brand_color', 'values.font']);

        $this->put('/app/cms/settings/theme', ['values' => ['brand_color' => '#FF5500', 'font' => 'inter', 'radius' => 'sharp', 'default_mode' => 'dark']])
            ->assertSessionHasNoErrors();

        $settings = app(Settings::class);
        $settings->flush();
        $this->assertSame('#ff5500', $settings->brandColor());

        $this->put('/app/cms/settings/navigation', ['values' => [
            'items' => [
                'a' => ['label' => ['id' => 'Karya', 'en' => 'Work'], 'url' => '/projects', 'new_tab' => '0'],
                'b' => ['label' => ['id' => 'Blog'], 'url' => 'https://blog.kodesign.id', 'new_tab' => '1'],
            ],
            'cta' => ['label' => ['id' => 'Ngobrol'], 'url' => '#contact'],
        ]])->assertSessionHasNoErrors();

        $this->get('/en')->assertOk()
            ->assertSee('--brand: #ff5500', false)
            ->assertSee('family=inter', false)
            ->assertSee('data-theme-default="dark"', false)
            ->assertSee('href="'.url('/en/projects').'"', false)
            ->assertSee('Work')
            ->assertSee('Ngobrol'); // label EN kosong → fallback ID

        $this->put('/app/cms/settings/general', ['values' => ['site_name' => '']])->assertSessionHasErrors('values.site_name');
        $this->put('/app/cms/settings/general', ['values' => ['site_name' => 'Kodesign Studio', 'tagline' => ['id' => 'Tagline']]])->assertSessionHasNoErrors();
        $this->get('/id')->assertSee('Kodesign Studio');
    }

    // ---------------------------------------------------------------- messages & profile

    public function test_messages_are_marked_read_and_deleted(): void
    {
        $this->actingAs($this->admin());
        $message = ContactMessage::query()->create(['name' => 'A', 'email' => 'a@b.co', 'message' => 'Halo halo halo']);

        $this->get("/app/cms/messages/{$message->id}")->assertOk()->assertSee('Halo halo halo');
        $this->assertNotNull($message->fresh()->read_at);

        $this->patch("/app/cms/messages/{$message->id}/toggle")->assertRedirect();
        $this->assertNull($message->fresh()->read_at);

        $this->delete("/app/cms/messages/{$message->id}")->assertRedirect('/app/cms/messages');
        $this->assertNull($message->fresh());
    }

    public function test_profile_password_change_requires_current_password(): void
    {
        $user = User::factory()->create(['password' => 'lama12345']);
        $this->actingAs($user);

        $this->put('/app/cms/profile', ['name' => 'Baru', 'email' => $user->email, 'password' => 'baru12345', 'password_confirmation' => 'baru12345'])
            ->assertSessionHasErrors('current_password');

        $this->put('/app/cms/profile', [
            'name' => 'Baru', 'email' => $user->email, 'current_password' => 'lama12345',
            'password' => 'baru12345', 'password_confirmation' => 'baru12345',
        ])->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('baru12345', $user->fresh()->password));
        $this->assertSame('Baru', $user->fresh()->name);
    }
}
