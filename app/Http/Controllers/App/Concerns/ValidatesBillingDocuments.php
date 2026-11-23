<?php

namespace App\Http\Controllers\App\Concerns;

use Illuminate\Http\Request;

/** Validasi bersama penawaran & invoice (item baris, diskon, PPN, catatan). */
trait ValidatesBillingDocuments
{
    /** @return array<string, mixed> */
    protected function validateDocument(Request $request, array $extra = []): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'issue_date' => ['nullable', 'date'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:1000'],
            'items.*.qty' => ['required', 'numeric', 'min:0.01', 'max:1000000'],
            'items.*.unit' => ['nullable', 'string', 'max:20'],
            'items.*.price' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'discount' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            'ppn' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'terms' => ['nullable', 'string', 'max:5000'],
            ...$extra,
        ], [], [
            'items' => 'item',
            'items.*.description' => 'deskripsi item',
            'items.*.qty' => 'jumlah',
            'items.*.price' => 'harga',
            'title' => 'judul',
            'due_date' => 'jatuh tempo',
            'valid_until' => 'berlaku sampai',
        ]);

        $data['ppn'] = $request->boolean('ppn');

        return $data;
    }
}
