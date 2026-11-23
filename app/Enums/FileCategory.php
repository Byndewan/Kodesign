<?php

namespace App\Enums;

enum FileCategory: string
{
    use HasOptions;

    case Deliverable = 'deliverable';
    case Document = 'document';
    case Asset = 'asset';
    case Attachment = 'attachment';

    public function label(): string
    {
        return match ($this) {
            self::Deliverable => 'Hasil kerja',
            self::Document => 'Dokumen',
            self::Asset => 'Aset dari klien',
            self::Attachment => 'Lampiran permintaan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Deliverable => 'success',
            self::Document => 'info',
            self::Asset => 'accent',
            self::Attachment => 'neutral',
        };
    }
}
