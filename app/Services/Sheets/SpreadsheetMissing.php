<?php

namespace App\Services\Sheets;

use RuntimeException;

/** Spreadsheet sudah dihapus dari Google Drive → akan dibuat ulang. */
class SpreadsheetMissing extends RuntimeException {}
