<?php

namespace App\Events\Billing;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Isi invoice yang sudah terbit diubah (jurnal perlu disesuaikan). Didengarkan modul pembukuan. */
class InvoiceRevised
{
    use Dispatchable;

    public function __construct(public Invoice $invoice) {}
}
