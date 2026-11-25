<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Error JavaScript yang dilaporkan browser pengguna (window.onerror / promise yang ditolak / error Vue).
 * Hanya pembawa data ke ErrorReporter: tidak pernah dilempar.
 */
final class BrowserError extends RuntimeException
{
    public function __construct(
        public readonly string $name,
        string $message,
        public readonly string $source,
        public readonly int $sourceLine,
        public readonly ?string $stack,
        public readonly string $pageUrl,
        public readonly string $kind,
    ) {
        parent::__construct($message);
    }

    /** Nama yang disimpan sebagai "exception" di Mode Developer, mis. Browser\TypeError. */
    public function label(): string
    {
        return 'Browser\\'.(preg_match('/^[A-Za-z][\w]{0,60}$/', $this->name) ? $this->name : 'Error');
    }
}
