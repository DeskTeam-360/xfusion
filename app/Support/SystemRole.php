<?php

namespace App\Support;

use App\Models\Company;
use App\Models\User;
use App\Models\WpUserMeta;

/**
 * The three roles of the system:
 *
 *  - Super Admin:   a WordPress administrator. Never the owner of a company; may be a member of one.
 *  - Admin Company: the owner of a company (wp_companies.user_id), so there is one per company.
 *  - Staff Company: everyone else. Leading a group (QBR) is a status inside the group, not a role.
 *
 * The role is derived from those two facts. The `user_role` user meta only keeps the label for
 * lists and filters. Which courses a person gets is separate: meta `course_package`.
 */
final class SystemRole
{
    public const SUPER_ADMIN = 'Super Admin';

    public const COMPANY_ADMIN = 'Company Admin';

    public const STAFF = 'Staff Company';

    public static function ownsAnyCompany(int $userId): bool
    {
        return $userId > 0 && Company::query()->where('user_id', $userId)->exists();
    }

    public static function ownsCompany(int $userId, int $companyId): bool
    {
        return $userId > 0 && $companyId > 0
            && Company::query()->whereKey($companyId)->where('user_id', $userId)->exists();
    }

    public static function of(int $userId): string
    {
        if (self::isSuperAdmin($userId)) {
            return self::SUPER_ADMIN;
        }

        return self::ownsAnyCompany($userId) ? self::COMPANY_ADMIN : self::STAFF;
    }

    /** Uncached: the answer can change within the request that changes a role. */
    public static function isSuperAdmin(int $userId): bool
    {
        $raw = WpUserMeta::query()
            ->where('user_id', $userId)
            ->where('meta_key', self::prefix().'capabilities')
            ->value('meta_value');
        $caps = is_string($raw) && $raw !== '' ? @unserialize($raw, ['allowed_classes' => false]) : null;

        return is_array($caps) && ! empty($caps['administrator']);
    }

    public static function syncLabel(int $userId): void
    {
        if ($userId > 0 && User::query()->whereKey($userId)->exists()) {
            self::setMeta($userId, 'user_role', self::of($userId));
        }
    }

    /** Grant or take away the WordPress administrator role. Callers check who is allowed to. */
    public static function setSuperAdmin(int $userId, bool $on): void
    {
        self::setMeta($userId, self::prefix().'capabilities', serialize([($on ? 'administrator' : 'subscriber') => true]));
        self::setMeta($userId, self::prefix().'user_level', $on ? 10 : 0);
    }

    /**
     * May $actor create (target null) or edit $targetId? Super Admins: anyone. Admin Company:
     * members of the company they own, never a Super Admin. Editors keep their own company.
     */
    public static function mayManageUser(?User $actor, ?int $companyId, ?int $targetId = null): bool
    {
        if ($actor === null) {
            return false;
        }
        $actorId = (int) $actor->ID;
        if (self::isSuperAdmin($actorId)) {
            return true;
        }

        $own = (int) CompanyAdmin::portalCompanyMetaId($actor);
        $raw = WpUserMeta::query()->where('user_id', $actorId)->where('meta_key', self::prefix().'capabilities')->value('meta_value');
        $caps = is_string($raw) ? @unserialize($raw, ['allowed_classes' => false]) : null;
        $editor = is_array($caps) && ! empty($caps['editor']);

        if ($own < 1 || (int) $companyId !== $own || ! ($editor || self::ownsCompany($actorId, $own))) {
            return false;
        }
        if ($targetId === null) {
            return true;
        }

        return ! self::isSuperAdmin($targetId)
            && (int) WpUserMeta::query()->where('user_id', $targetId)->where('meta_key', 'company')->value('meta_value') === $own;
    }

    private static function setMeta(int $userId, string $key, mixed $value): void
    {
        WpUserMeta::updateOrCreate(['user_id' => $userId, 'meta_key' => $key], ['meta_value' => $value]);
    }

    private static function prefix(): string
    {
        return (string) config('app.wp_prefix', 'wp_');
    }
}
