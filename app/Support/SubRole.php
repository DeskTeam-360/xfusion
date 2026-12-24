<?php

namespace App\Support;

use App\Models\WpUserMeta;

/**
 * Company sub-role stored in user meta `sub_role`. Separate from the system role
 * (Super Admin / Admin Company / Staff Company) and from course access.
 */
final class SubRole
{
    public const META_KEY = 'sub_role';

    public const COMPANY_OWNER = 'company_owner';

    public const EXECUTIVE = 'executive';

    public const LEADERSHIP = 'leadership';

    public const INDIVIDUAL = 'individual';

    /** @return array<string, string> slug => label */
    public static function labels(): array
    {
        return [
            self::COMPANY_OWNER => 'Company owner',
            self::EXECUTIVE => 'Executive',
            self::LEADERSHIP => 'Leadership',
            self::INDIVIDUAL => 'Individual',
        ];
    }

    /** @return list<array{value: string, title: string}> */
    public static function options(): array
    {
        $options = [];
        foreach (self::labels() as $value => $title) {
            $options[] = ['value' => $value, 'title' => $title];
        }

        return $options;
    }

    public static function isValid(?string $value): bool
    {
        return is_string($value) && array_key_exists($value, self::labels());
    }

    public static function normalize(?string $value): string
    {
        return self::isValid($value) ? $value : self::INDIVIDUAL;
    }

    public static function label(?string $value): string
    {
        return self::labels()[self::normalize($value)];
    }

    public static function of(int $userId): string
    {
        if ($userId < 1) {
            return self::INDIVIDUAL;
        }

        $raw = WpUserMeta::query()
            ->where('user_id', $userId)
            ->where('meta_key', self::META_KEY)
            ->value('meta_value');

        return self::normalize(is_string($raw) ? $raw : null);
    }

    public static function save(int $userId, ?string $value): void
    {
        if ($userId < 1) {
            return;
        }

        WpUserMeta::updateOrCreate(
            ['user_id' => $userId, 'meta_key' => self::META_KEY],
            ['meta_value' => self::normalize($value)]
        );
    }
}
