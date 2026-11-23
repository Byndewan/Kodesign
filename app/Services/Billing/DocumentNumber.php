<?php

namespace App\Services\Billing;

use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen berurutan per bulan tanpa celah: INV-2611-001, QUO-2611-001, KW-2611-001.
 * Baris urutan dikunci (SELECT … FOR UPDATE) agar dua founder yang menerbitkan bersamaan
 * tidak pernah mendapat nomor yang sama.
 */
class DocumentNumber
{
    public function next(string $key, string $prefix): string
    {
        $period = now()->format('ym');

        $number = DB::transaction(function () use ($key, $period) {
            DB::table('number_sequences')->insertOrIgnore(['key' => $key, 'period' => $period, 'last' => 0]);

            $row = DB::table('number_sequences')->where('key', $key)->where('period', $period)->lockForUpdate()->first();
            $next = (int) $row->last + 1;
            DB::table('number_sequences')->where('id', $row->id)->update(['last' => $next]);

            return $next;
        });

        $prefix = trim(preg_replace('/[^A-Za-z0-9\/-]/', '', $prefix) ?: strtoupper($key), '-');

        return $prefix.'-'.$period.'-'.str_pad((string) $number, 3, '0', STR_PAD_LEFT);
    }
}
