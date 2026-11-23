<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\ClientProject;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Quote;
use Illuminate\Database\Eloquent\Model;

/**
 * Mencatat setiap kejadian penting (siapa, apa, kapan) — riwayat lengkap
 * dari project dibuat sampai selesai.
 */
class ActivityLog
{
    /**
     * @param  bool  $client  tampil juga di timeline portal klien
     * @param  array<string, mixed>  $properties  parameter untuk teks terjemahan portal
     */
    public static function project(ClientProject $project, string $event, string $description, bool $client = false, ?Model $subject = null, array $properties = []): Activity
    {
        return static::write([
            'client_project_id' => $project->id,
            'lead_id' => null,
        ], $event, $description, $client, $subject, $properties);
    }

    public static function lead(Lead $lead, string $event, string $description, ?Model $subject = null, array $properties = []): Activity
    {
        return static::write([
            'client_project_id' => null,
            'lead_id' => $lead->id,
        ], $event, $description, false, $subject ?? $lead, $properties);
    }

    /**
     * Kejadian tagihan (penawaran/invoice/pembayaran): masuk riwayat project bila terkait project,
     * riwayat klien, dan riwayat lead (untuk penawaran sebelum deal).
     */
    public static function billing(Invoice|Quote $document, string $event, string $description, bool $client = false, ?Model $subject = null, array $properties = []): Activity
    {
        return static::write([
            'client_project_id' => $document->client_project_id,
            'client_id' => $document->client_id,
            'lead_id' => $document instanceof Quote ? $document->lead_id : null,
        ], $event, $description, $client && $document->client_project_id !== null, $subject ?? $document, $properties);
    }

    protected static function write(array $scope, string $event, string $description, bool $client, ?Model $subject, array $properties): Activity
    {
        $causer = auth('web')->user() ?? auth('client')->user();

        return Activity::query()->create($scope + [
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'causer_type' => $causer?->getMorphClass(),
            'causer_id' => $causer?->getKey(),
            'event' => $event,
            'description' => mb_substr($description, 0, 500),
            'properties' => $properties ?: null,
            'visible_to_client' => $client,
        ]);
    }
}
