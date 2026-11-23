<?php

namespace App\Enums;

enum LeadStage: string
{
    use HasOptions;

    case New = 'new';
    case Contacted = 'contacted';
    case Proposal = 'proposal';
    case Negotiation = 'negotiation';
    case Won = 'won';
    case Lost = 'lost';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Lead baru',
            self::Contacted => 'Dihubungi',
            self::Proposal => 'Proposal',
            self::Negotiation => 'Negosiasi',
            self::Won => 'Deal',
            self::Lost => 'Batal',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::New => 'info',
            self::Contacted => 'neutral',
            self::Proposal => 'accent',
            self::Negotiation => 'warning',
            self::Won => 'success',
            self::Lost => 'danger',
        };
    }

    /** Tahap yang masih berjalan (kolom pipeline aktif). */
    public function isOpen(): bool
    {
        return ! in_array($this, [self::Won, self::Lost], true);
    }
}
