<?php

namespace App\Support;

use App\Enums\UserRole;

/**
 * Builds safe, server-owned in-app destination paths. Never accepts arbitrary
 * client URLs; destinations are derived from persisted records only.
 */
final class NotificationDestinations
{
    public static function coursePlayer(?string $coursePublicId): ?string
    {
        if (blank($coursePublicId)) {
            return null;
        }

        return '/courseplayer?course='.rawurlencode((string) $coursePublicId);
    }

    public static function courseDetail(?string $coursePublicId, ?string $tab = null): ?string
    {
        if (blank($coursePublicId)) {
            return null;
        }

        $path = '/courses/'.rawurlencode((string) $coursePublicId);

        return $tab !== null && $tab !== '' ? $path.'?tab='.rawurlencode($tab) : $path;
    }

    public static function instructorCourseEdit(?string $coursePublicId): ?string
    {
        if (blank($coursePublicId)) {
            return null;
        }

        return '/instructor/courses/'.rawurlencode((string) $coursePublicId).'/edit';
    }

    public static function instructorQuestions(): string
    {
        return '/instructor?tab=qa';
    }

    public static function studentOrders(): string
    {
        return '/student?tab=orders';
    }

    public static function studentCertificates(): string
    {
        return '/student?tab=certificates';
    }

    public static function dashboardForRole(UserRole|string|null $role): string
    {
        $value = $role instanceof UserRole ? $role->value : (string) $role;

        return match ($value) {
            UserRole::Instructor->value => '/instructor',
            UserRole::Admin->value => '/admin',
            default => '/student',
        };
    }

    public static function safeInternal(?string $url): ?string
    {
        if ($url === null || $url === '') {
            return null;
        }

        return str_starts_with($url, '/') && ! str_starts_with($url, '//') ? $url : null;
    }
}
