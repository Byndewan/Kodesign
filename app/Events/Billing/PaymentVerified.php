<?php

namespace App\Events\Billing;

use App\Models\Payment;
use Illuminate\Foundation\Events\Dispatchable;

/** Pembayaran diverifikasi (kas/bank & PPh 23 dibayar dimuka). Didengarkan modul pembukuan. */
class PaymentVerified
{
    use Dispatchable;

    public function __construct(public Payment $payment) {}
}
