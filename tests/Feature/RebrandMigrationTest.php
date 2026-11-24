<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RebrandMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_brand_text_is_renamed_but_file_paths_are_kept(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'general'], [
            'value' => json_encode([
                'site_name' => 'kodesign',
                'logo' => 'uploads/2026/11/logo-kodesign.png',
                'copyright' => ['id' => '© {year} Kodesign. Hak cipta.', 'en' => '© {year} KODESIGN.'],
            ]),
        ]);
        $pageId = DB::table('pages')->insertGetId([
            'title' => json_encode(['id' => 'Tentang kodesign']),
            'slug' => 'tentang',
            'status' => 'published',
        ]);
        DB::table('contact_messages')->insert([
            'name' => 'Budi', 'email' => 'budi@example.com', 'message' => 'Halo kodesign, mau tanya.',
        ]);

        (require database_path('migrations/2026_11_28_000001_rename_brand_to_codevas.php'))->up();

        $general = json_decode(DB::table('settings')->where('key', 'general')->value('value'), true);
        $this->assertSame('codevas', $general['site_name']);
        $this->assertSame('uploads/2026/11/logo-kodesign.png', $general['logo']);
        $this->assertSame('© {year} Codevas. Hak cipta.', $general['copyright']['id']);
        $this->assertSame('© {year} CODEVAS.', $general['copyright']['en']);

        $this->assertSame(['id' => 'Tentang codevas'], json_decode(DB::table('pages')->where('id', $pageId)->value('title'), true));

        // Pesan dari pengunjung adalah riwayat, tidak diubah.
        $this->assertSame('Halo kodesign, mau tanya.', DB::table('contact_messages')->value('message'));
    }
}
