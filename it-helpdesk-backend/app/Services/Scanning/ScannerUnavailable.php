<?php

namespace App\Services\Scanning;

use RuntimeException;

/** The scanner could not give a verdict: unreachable, timed out, or it answered with an error. */
class ScannerUnavailable extends RuntimeException {}
