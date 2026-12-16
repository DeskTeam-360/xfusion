<?php

namespace App\Http\Middleware;

use App\Models\CompanyGroup;
use App\Models\WpUserMeta;
use App\Support\CompanyAdmin;
use App\Support\SystemRole;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Who may open which signed-in page of the admin site. Deny by default: a route that is not
 * listed here is for Super Admins only, so a new page is closed until someone opens it on purpose.
 *
 *  - Super Admin: everything.
 *  - Admin Company (and WordPress editors): the pages of their own company and of its members.
 *  - Staff Company: the dashboard only.
 */
final class EnsurePageAccess
{
    /** Any signed-in person. The company.portal.* routes have their own middleware as well. */
    private const OPEN = [
        'dashboard', 'wp-sso', 'template-download',
        'company.portal.dashboard', 'company.portal.users', 'company.portal.users.create',
    ];

    /** Route name => parameter holding a company id, which must be the person's own company. */
    private const COMPANY = [
        'company.show' => 'id', 'company.dashboard' => 'id', 'company.show-detail' => 'id',
        'company.activity-detail' => 'id', 'company.add-employee' => 'id',
        'company.progress' => 'id', 'company.schedule' => 'id', 'company.schedule-create' => 'id',
        'company.edit' => 'company', 'export-user-company' => 'id',
        'to-import-user-company' => 'id', 'template-download-company' => 'id',
    ];

    /** Route name => parameter holding a user id, who must be a member the person may manage. */
    private const MEMBER = [
        'user.edit' => 'user', 'user.show' => 'user', 'user.detail' => 'user',
        'user.course' => 'user', 'user.course.details' => 'user', 'user.show-access' => 'user',
        'user.connect-keap' => 'user', 'user.tag-list' => 'userId',
    ];

    /** Both: {id} is the company, the second parameter a member of it. */
    private const COMPANY_AND_MEMBER = [
        'company.edit-employee' => 'employee',
        'company.schedule-user' => 'user',
        'company.result-user' => 'user',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        abort_unless($user !== null, 403);

        $uid = (int) $user->ID;
        $route = $request->route();
        $name = (string) $route?->getName();

        if (in_array($name, self::OPEN, true) || SystemRole::isSuperAdmin($uid)) {
            return $next($request);
        }

        $own = (int) CompanyAdmin::portalCompanyMetaId($user);
        // True only for the owner of $own, or an editor assigned to it.
        abort_unless(SystemRole::mayManageUser($user, $own), 403);

        // Pages their own forms redirect to after saving.
        if ($name === 'user.index') {
            return redirect()->route('company.portal.users');
        }
        if ($name === 'company.index') {
            return redirect()->route('company.show-detail', $own);
        }

        $param = fn (string $key): int => (int) $route->parameter($key);

        $allowed = match (true) {
            isset(self::COMPANY[$name]) => $param(self::COMPANY[$name]) === $own,
            isset(self::MEMBER[$name]) => SystemRole::mayManageUser($user, $own, $param(self::MEMBER[$name])),
            isset(self::COMPANY_AND_MEMBER[$name]) => $param('id') === $own
                && SystemRole::mayManageUser($user, $own, $param(self::COMPANY_AND_MEMBER[$name])),
            $name === 'company-group.create' => (int) $request->query('company') === $own,
            in_array($name, ['company-group.edit', 'company-group.destroy'], true) => (int) CompanyGroup::query()
                ->whereKey($param('company_group'))->value('company_id') === $own,
            $name === 'user.keap-mail-send' => $this->contactIsManageable($user, $own, (string) $route->parameter('contactId')),
            default => false,
        };
        abort_unless($allowed, 403);

        return $next($request);
    }

    private function contactIsManageable($user, int $own, string $contactId): bool
    {
        if ($contactId === '') {
            return false;
        }
        $target = (int) WpUserMeta::query()
            ->where('meta_key', 'keap_contact_id')->where('meta_value', $contactId)->value('user_id');

        return $target > 0 && SystemRole::mayManageUser($user, $own, $target);
    }
}
