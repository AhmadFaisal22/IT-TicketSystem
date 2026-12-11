<?php

namespace App\Services\Scanning;

/** Used when no scanner is configured (CLAMAV_HOST is empty): every file passes. */
class NullScanner implements Scanner
{
    public function scan(string $path): ?string
    {
        return null;
    }
}
