<?php

namespace App\Http\Controllers\Admin\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait ReordersRecords
{
    /** Simpan urutan baru dari drag & drop: ids[] berurutan → sort_order 0..n. */
    protected function applyOrder(Request $request, Builder $scope): JsonResponse
    {
        $ids = $request->validate([
            'ids' => ['required', 'array', 'max:500'],
            'ids.*' => ['integer', 'distinct'],
        ])['ids'];

        $ids = array_map('intval', $ids);
        $existing = (clone $scope)->whereKey($ids)->pluck('id')->map(fn ($id) => (int) $id)->all();

        if (count($existing) !== count($ids)) {
            return response()->json(['message' => 'Data urutan tidak valid. Muat ulang halaman.'], 422);
        }

        DB::transaction(function () use ($ids, $scope) {
            foreach ($ids as $index => $id) {
                (clone $scope)->whereKey($id)->update(['sort_order' => $index]);
            }
        });

        return response()->json(['message' => 'Urutan disimpan.']);
    }
}
