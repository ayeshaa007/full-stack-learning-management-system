<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeThumbnail implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === null || $value === '') {
            return;
        }

        if (! is_string($value)) {
            $fail('The thumbnail must be a valid image URL or image data URL.');

            return;
        }

        $isHttpUrl = filter_var($value, FILTER_VALIDATE_URL) !== false
            && preg_match('#^https?://#i', $value) === 1;

        $isImageDataUrl = preg_match(
            '#^data:image/(?:png|jpe?g|gif|webp);base64,[A-Za-z0-9+/=\s]+$#i',
            $value
        ) === 1;

        if (! $isHttpUrl && ! $isImageDataUrl) {
            $fail('The thumbnail must start with http://, https://, or be a base64 image data URL.');
        }
    }
}
