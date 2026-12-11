<?php

namespace App\Rules;

use App\Services\Scanning\Scanner;
use App\Services\Scanning\ScannerUnavailable;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

/**
 * Passes an uploaded file through the virus scanner. Put it last, after
 * `bail` and the type/size rules, so only files that are otherwise
 * acceptable are scanned.
 *
 * When a scanner is configured but cannot be reached the file is refused:
 * an outage must not become a way to get unscanned files in.
 */
class VirusFree implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile || !$value->isValid()) {
            return; // the `file` rule reports this
        }

        try {
            $threat = app(Scanner::class)->scan($value->getRealPath());
        } catch (ScannerUnavailable $e) {
            report($e);
            $fail('Files cannot be uploaded right now because the virus scanner is not responding. Please try again in a few minutes.');

            return;
        }

        if ($threat !== null) {
            Log::warning('Upload blocked by virus scan', [
                'threat' => $threat,
                'file' => $value->getClientOriginalName(),
                'user_id' => auth()->id(),
            ]);
            $fail('This file was blocked because the virus scanner flagged it.');
        }
    }
}
