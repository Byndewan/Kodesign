<?php

namespace App\Services\Billing;

use RuntimeException;

/** Aturan tagihan dilanggar (mis. membatalkan invoice yang sudah dibayar). Pesan ditampilkan ke pengguna. */
class BillingException extends RuntimeException {}
