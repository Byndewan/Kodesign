<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Aksi ditolak karena aturan bisnis (mis. tahapan sudah disetujui, lead sudah dikonversi).
 * Pesannya untuk pengguna — tampil sebagai notifikasi, bukan halaman error — dan tidak
 * dicatat sebagai error di Mode Developer karena memang bukan bug.
 */
class ActionNotAllowed extends RuntimeException {}
