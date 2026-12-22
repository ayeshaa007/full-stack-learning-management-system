<?php

namespace App\Support;

final class CourseLevel
{
    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return ['Beginner', 'Intermediate', 'Advanced'];
    }
}
