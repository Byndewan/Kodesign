<?php

namespace App\Models\Concerns;

/**
 * Item baris + perhitungan total untuk penawaran & invoice.
 * DPP = subtotal − diskon; PPN = DPP × tarif; total = DPP + PPN. Semua dibulatkan ke Rupiah.
 */
trait HasLineItems
{
    /**
     * Normalisasi item dari form & hitung ulang semua total.
     *
     * @param  list<array{description: string, qty: int|float|string, unit?: string|null, price: int|string}>  $items
     */
    public function fillItems(array $items, int $discount = 0, float $ppnRate = 0): static
    {
        $rows = [];
        foreach (array_values($items) as $item) {
            $qty = round((float) $item['qty'], 2);
            $price = (int) $item['price'];
            $rows[] = [
                'description' => trim((string) $item['description']),
                'qty' => $qty == (int) $qty ? (int) $qty : $qty,
                'unit' => isset($item['unit']) && trim((string) $item['unit']) !== '' ? trim((string) $item['unit']) : null,
                'price' => $price,
                'amount' => (int) round($qty * $price),
            ];
        }

        $subtotal = array_sum(array_column($rows, 'amount'));
        $discount = max(0, min($discount, $subtotal));
        $dpp = $subtotal - $discount;
        $ppn = (int) round($dpp * $ppnRate / 100);

        $this->items = $rows;
        $this->subtotal = $subtotal;
        $this->discount = $discount;
        $this->ppn_rate = $ppnRate;
        $this->ppn_amount = $ppn;
        $this->total = $dpp + $ppn;

        return $this;
    }

    /** Dasar pengenaan pajak (sebelum PPN). */
    public function dpp(): int
    {
        return (int) $this->subtotal - (int) $this->discount;
    }
}
