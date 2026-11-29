<?php

namespace App\Services\Sheets;

use RuntimeException;

/** Akses aplikasi sudah dicabut dari akun Google (invalid_grant) → harus dihubungkan ulang. */
class GoogleAccessRevoked extends RuntimeException {}
