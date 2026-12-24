<?php

namespace App\Support;

use App\Models\Company;
use App\Models\CompanyGroup;
use Illuminate\Support\Collection;

/**
 * Who may see or change FUSION records, using company membership and the
 * sub_role user meta. Super Admin still sees every company. Only the
 * company_owner sub-role (or Super Admin, for ARP / QBR / ARR) may add or edit.
 */
final class FusionAccess
{
    /** @return Collection<int, int> */
    public static function viewableCompanyIds(int $userId): Collection
    {
        if ($userId < 1) {
            return collect();
        }

        if (WpAdmin::isAdministrator($userId)) {
            return Company::query()->pluck('id')->map(fn ($id) => (int) $id)->values();
        }

        return CompanyMembership::companyIdsFor($userId);
    }

    public static function canViewCompany(int $userId, int $companyId): bool
    {
        return $companyId > 0 && self::viewableCompanyIds($userId)->contains($companyId);
    }

    /** Company owner of this company. Super Admin is not included. */
    public static function isCompanyOwnerOf(int $userId, int $companyId): bool
    {
        return $companyId > 0
            && SubRole::of($userId) === SubRole::COMPANY_OWNER
            && CompanyMembership::companyIdsFor($userId)->contains($companyId);
    }

    /**
     * Companies whose ARP, QBR or ARR this user may add or edit.
     *
     * @return Collection<int, int>
     */
    public static function editableOrgCompanyIds(int $userId): Collection
    {
        if ($userId < 1) {
            return collect();
        }

        if (WpAdmin::isAdministrator($userId)) {
            return self::viewableCompanyIds($userId);
        }

        if (SubRole::of($userId) !== SubRole::COMPANY_OWNER) {
            return collect();
        }

        return CompanyMembership::companyIdsFor($userId);
    }

    public static function canEditOrgCompany(int $userId, int $companyId): bool
    {
        return $companyId > 0 && self::editableOrgCompanyIds($userId)->contains($companyId);
    }

    /**
     * Groups whose QBR this user may add or edit.
     *
     * @return Collection<int, int>
     */
    public static function editableGroupIds(int $userId): Collection
    {
        $companyIds = self::editableOrgCompanyIds($userId);
        if ($companyIds->isEmpty()) {
            return collect();
        }

        return CompanyGroup::query()
            ->whereIn('company_id', $companyIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    /**
     * Groups whose QBR this user may see.
     *
     * @return Collection<int, int>
     */
    public static function viewableGroupIds(int $userId): Collection
    {
        $companyIds = self::viewableCompanyIds($userId);
        if ($companyIds->isEmpty()) {
            return collect();
        }

        return CompanyGroup::query()
            ->whereIn('company_id', $companyIds)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }
}
