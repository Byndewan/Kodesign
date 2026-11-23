<?php

namespace App\Events\Billing;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/** Verifikasi pembayaran dibatalkan (jurnal dibalik). Didengarkan modul pembukuan. */
class PaymentReversed
{
    use Dispatchable;

    public function __construct(public Payment $payment) {}
}
