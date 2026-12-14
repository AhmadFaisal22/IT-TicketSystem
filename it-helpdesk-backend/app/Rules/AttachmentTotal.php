<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

class AttachmentTotal implements ValidationRule
{
    // Leave space for multipart headers and form fields below the 21 MiB HTTP limit.
    private const MAX_BYTES = 20 * 1024 * 1024;

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $bytes = 0;
        foreach ($value as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $bytes += $file->getSize();
            }
        }
        if ($bytes > self::MAX_BYTES) {
            $fail('Attachments must not exceed 20 MiB in total.');
        }
    }
}
