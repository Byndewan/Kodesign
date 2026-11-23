<?php

namespace Tests\Feature;

use App\Models\Project;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PruneUploadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_old_unreferenced_files_are_deleted(): void
    {
        $disk = Storage::fake('uploads');

        $files = [
            'used' => '2026/01/aaaaaaaaaaaaaaaa.png',
            'usedVariant' => '2026/01/aaaaaaaaaaaaaaaa-640.webp',
            'gallery' => '2026/01/bbbbbbbbbbbbbbbb.jpg',
            'orphan' => '2026/01/cccccccccccccccc.png',
            'orphanVariant' => '2026/01/cccccccccccccccc-640.webp',
            'fresh' => '2026/01/dddddddddddddddd.png',
        ];

        foreach ($files as $key => $path) {
            $disk->put($path, 'x');

            if ($key !== 'fresh') {
                touch($disk->path($path), now()->subDays(3)->getTimestamp());
            }
        }

        Project::query()->create([
            'title' => ['id' => 'P'], 'slug' => 'p', 'status' => 'done',
            'cover' => $files['used'], 'gallery' => [$files['gallery']],
        ]);

        $this->artisan('kodesign:prune-uploads')->assertSuccessful();

        $disk->assertExists([$files['used'], $files['usedVariant'], $files['gallery'], $files['fresh']]);
        $disk->assertMissing([$files['orphan'], $files['orphanVariant']]);
    }
}
