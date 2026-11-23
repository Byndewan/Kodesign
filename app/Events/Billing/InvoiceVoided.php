<?php

namespace App\Events\Billing;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Invoice dibatalkan (jurnal dibalik). Didengarkan modul pembukuan. */
class InvoiceVoided
{
    use Dispatchable;

    public function __construct(public Invoice $invoice) {}
}
