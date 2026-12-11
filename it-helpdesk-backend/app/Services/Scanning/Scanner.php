<?php

namespace App\Services\Scanning;

interface Scanner
{
    /**
     * Checks a file for malware.
     *
     * @return string|null the name of what was found, or null when the file is clean
     *
     * @throws ScannerUnavailable when the file could not be checked
     */
    public function scan(string $path): ?string;
}
