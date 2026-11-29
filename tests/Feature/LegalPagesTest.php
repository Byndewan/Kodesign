<?php

namespace Tests\Feature;

use App\Support\ContentCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LegalPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_privacy_policy_and_terms_exist_in_both_languages(): void
    {
        $this->get('/id/privacy-policy')->assertOk()->assertSee('Kebijakan Privasi')->assertSee('drive.file')->assertSee('Limited Use');
        $this->get('/en/privacy-policy')->assertOk()->assertSee('Privacy Policy')->assertSee('Google API Services User Data Policy');
        $this->get('/id/terms-of-service')->assertOk()->assertSee('Syarat Layanan')->assertSee('seluruh tagihan project lunas', false);
        $this->get('/en/terms-of-service')->assertOk()->assertSee('Terms of Service');
    }

    public function test_footer_links_to_the_legal_pages(): void
    {
        $this->get('/id')->assertOk()
            ->assertSee(route('page', ['locale' => 'id', 'slug' => 'privacy-policy']), false)
            ->assertSee(route('page', ['locale' => 'id', 'slug' => 'terms-of-service']), false);
    }

    public function test_optimize_refreshes_the_public_html_cache(): void
    {
        $before = ContentCache::instance()->version();

        $this->artisan('codevas:refresh-content')->assertSuccessful();

        $this->assertNotSame($before, (new ContentCache)->version());
    }
}
