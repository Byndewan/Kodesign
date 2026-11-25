<?php

namespace App\Services\Billing;

use App\Exceptions\ActionNotAllowed;

/** Aturan tagihan dilanggar (mis. membatalkan invoice yang sudah dibayar). Pesan ditampilkan ke pengguna. */
class BillingException extends ActionNotAllowed {}
