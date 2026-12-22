<?php

namespace App\Support;

use App\Enums\LessonContentType;

final class LessonContentValidator
{
    /**
     * Return an error message when the required content reference is missing.
     */
    public static function violation(?string $contentType, ?string $contentUrl, ?string $contentBody): ?string
    {
        if ($contentType === null || $contentType === '') {
            return 'A lesson content type is required.';
        }

        if ($contentType === LessonContentType::Video->value) {
            return blank($contentUrl) ? 'A video lesson requires a content URL.' : null;
        }

        if ($contentType === LessonContentType::Link->value) {
            return blank($contentUrl) ? 'A link lesson requires a content URL.' : null;
        }

        if ($contentType === LessonContentType::Article->value) {
            return blank($contentBody) ? 'An article lesson requires content text.' : null;
        }

        return 'The selected lesson content type is invalid.';
    }
}
