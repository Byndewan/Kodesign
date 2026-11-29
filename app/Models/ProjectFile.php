<?php

namespace App\Models;

use App\Enums\FileCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\URL;

/** File project — disimpan privat, diunduh lewat signed URL. */
class ProjectFile extends Model
{
    use Concerns\Audited;

    public const DISK = 'local';

    protected $fillable = [
        'client_project_id', 'project_request_id', 'uploader_type', 'uploader_id', 'name', 'path', 'mime', 'size', 'category', 'visible_to_client',
    ];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return [
            'category' => FileCategory::class,
            'size' => 'integer',
            'visible_to_client' => 'boolean',
        ];
    }

    public function project(): BelongsTo
    {
        return $this->belongsTo(ClientProject::class, 'client_project_id');
    }

    public function uploader(): MorphTo
    {
        return $this->morphTo();
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mime, 'image/');
    }

    public function url(): string
    {
        return URL::temporarySignedRoute('files.download', now()->addHours(12), ['file' => $this->id]);
    }
}
