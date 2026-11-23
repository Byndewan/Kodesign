<?php

namespace App\Models;

use App\Models\Concerns\BumpsContentVersion;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Founder extends Model
{
    use BumpsContentVersion, HasTranslations;

    public const SOCIALS = [
        'linkedin' => 'LinkedIn',
        'instagram' => 'Instagram',
        'github' => 'GitHub',
        'dribbble' => 'Dribbble',
        'behance' => 'Behance',
        'x' => 'X / Twitter',
        'website' => 'Website',
        'email' => 'Email',
    ];

    protected array $translatable = ['role', 'bio', 'quote'];

    protected $fillable = ['name', 'role', 'bio', 'quote', 'photo', 'socials', 'is_visible', 'sort_order'];

    protected function casts(): array
    {
        return [
            'socials' => 'array',
            'is_visible' => 'boolean',
            'sort_order' => 'integer',
        ];
    }

    public function scopeVisible(Builder $query): void
    {
        $query->where('is_visible', true);
    }

    public function scopeOrdered(Builder $query): void
    {
        $query->orderBy('sort_order')->orderBy('id');
    }

    /** @return array<string, string> network => url (hanya yang terisi) */
    public function socialLinks(): array
    {
        $links = [];

        foreach ((array) $this->socials as $network => $url) {
            if (! array_key_exists($network, self::SOCIALS) || ! is_string($url) || trim($url) === '') {
                continue;
            }

            $url = trim($url);
            $links[$network] = $network === 'email' && ! str_starts_with($url, 'mailto:') ? 'mailto:'.$url : $url;
        }

        return $links;
    }
}
