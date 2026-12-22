<?php

namespace App\Enums;

enum LessonContentType: string
{
    case Video = 'video';
    case Article = 'article';
    case Link = 'link';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
