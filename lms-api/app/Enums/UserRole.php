<?php

namespace App\Enums;

enum UserRole: string
{
    case Student = 'student';
    case Instructor = 'instructor';
    case Admin = 'admin';

    /**
     * Roles that may be self-selected through public registration.
     *
     * @return array<int, string>
     */
    public static function publicValues(): array
    {
        return [self::Student->value, self::Instructor->value];
    }

    /**
     * All role values.
     *
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(static fn (self $role): string => $role->value, self::cases());
    }
}
