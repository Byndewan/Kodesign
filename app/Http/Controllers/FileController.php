<?php

namespace App\Http\Controllers;

use App\Models\ProjectFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Unduh file project lewat signed URL (dibuat hanya untuk tim / klien pemilik project). */
class FileController extends Controller
{
    public function __invoke(ProjectFile $file): StreamedResponse
    {
        $disk = Storage::disk(ProjectFile::DISK);
        abort_unless($disk->exists($file->path), 404);

        $inline = $file->isImage() || $file->mime === 'application/pdf';

        return $disk->response($file->path, $file->name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; img-src 'self'; style-src 'unsafe-inline'",
        ], $inline ? 'inline' : 'attachment');
    }
}
