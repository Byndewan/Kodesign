<?php

namespace App\Events\Billing;

use App\Models\Invoice;
use Illuminate\Foundation\Events\Dispatchable;

/** Invoice diterbitkan (piutang & pendapatan diakui). Didengarkan modul pembukuan. */
class InvoiceIssued
{
    use Dispatchable;

    public function __construct(public Invoice $invoice) {}
}
