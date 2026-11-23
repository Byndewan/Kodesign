<?php

namespace App\Services;

use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Menyimpan gambar upload CMS. File asli selalu disimpan; bila server mendukung WebP (GD),
 * versi responsif (-640.webp, -1280.webp) dibuat untuk srcset. Jika tidak didukung,
 * situs tetap berjalan normal memakai file asli.
 */
class ImageService
{
    /** Batas piksel agar GD tidak kehabisan memori. */
    private const MAX_PIXELS = 30_000_000;

    public function disk(): Filesystem
    {
        return Storage::disk(config('kodesign.uploads.disk'));
    }

    /** @return array{path: string, url: string, width: int|null, height: int|null} */
    public function store(UploadedFile $file): array
    {
        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $extension = $extension === 'jpeg' ? 'jpg' : $extension;

        $directory = now()->format('Y/m');
        $name = Str::lower((string) Str::ulid());
        $path = $file->storeAs($directory, "{$name}.{$extension}", config('kodesign.uploads.disk'));

        $absolute = $this->disk()->path($path);
        $size = @getimagesize($absolute) ?: [null, null];

        $this->makeVariants($absolute, $extension);

        return [
            'path' => $path,
            'url' => upload_url($path),
            'width' => $size[0],
            'height' => $size[1],
        ];
    }

    public static function supportsWebp(): bool
    {
        return function_exists('imagewebp') && (imagetypes() & IMG_WEBP);
    }

    public static function variantPath(string $path, int $width): string
    {
        return preg_replace('/\.[a-z0-9]+$/i', '', $path)."-{$width}.webp";
    }

    /** @var array<string, array{0: int|null, 1: int|null}> memo per proses */
    protected array $sizes = [];

    /** @var array<string, string|null> */
    protected array $srcsets = [];

    /**
     * srcset bila varian WebP tersedia, atau null.
     * Dibaca langsung dari disk lokal (lebih cepat daripada query cache) dan di-memo.
     */
    public function srcset(string $path): ?string
    {
        if (array_key_exists($path, $this->srcsets)) {
            return $this->srcsets[$path];
        }

        $root = $this->disk()->path('');
        $parts = [];

        foreach (config('kodesign.uploads.responsive_widths', []) as $width) {
            $variant = static::variantPath($path, $width);

            if (is_file($root.$variant)) {
                $parts[] = upload_url($variant)." {$width}w";
            }
        }

        if ($parts !== [] && ($width = $this->dimensions($path)[0])) {
            $parts[] = upload_url($path)." {$width}w";
        }

        return $this->srcsets[$path] = $parts === [] ? null : implode(', ', $parts);
    }

    /** @return array{0: int|null, 1: int|null} */
    public function dimensions(string $path): array
    {
        if (! array_key_exists($path, $this->sizes)) {
            $size = is_file($file = $this->disk()->path($path)) ? @getimagesize($file) : false;
            $this->sizes[$path] = $size ? [$size[0], $size[1]] : [null, null];
        }

        return $this->sizes[$path];
    }

    protected function makeVariants(string $absolute, string $extension): void
    {
        if (! static::supportsWebp() || $extension === 'gif') {
            return;
        }

        try {
            $image = $this->load($absolute, $extension);

            if (! $image) {
                return;
            }

            $width = imagesx($image);

            foreach (config('kodesign.uploads.responsive_widths', []) as $target) {
                if ($width <= $target) {
                    continue;
                }

                $resized = imagescale($image, $target, -1, IMG_BICUBIC);

                if ($resized === false) {
                    continue;
                }

                imagealphablending($resized, false);
                imagesavealpha($resized, true);
                imagewebp($resized, static::variantPath($absolute, $target), 82);
                imagedestroy($resized);
            }

            imagedestroy($image);
        } catch (Throwable $e) {
            Log::warning('Gagal membuat varian gambar: '.$e->getMessage(), ['file' => $absolute]);
        }
    }

    protected function load(string $absolute, string $extension): ?GdImage
    {
        $size = @getimagesize($absolute);

        if (! $size || ($size[0] * $size[1]) > self::MAX_PIXELS) {
            return null;
        }

        $types = imagetypes();

        $image = match (true) {
            $extension === 'jpg' && ($types & IMG_JPG) => @imagecreatefromjpeg($absolute),
            $extension === 'png' && ($types & IMG_PNG) => @imagecreatefrompng($absolute),
            $extension === 'webp' && ($types & IMG_WEBP) => @imagecreatefromwebp($absolute),
            default => false,
        };

        return $image instanceof GdImage ? $image : null;
    }
}
